"""
============================================================
 SECUENCIAS  ·  envío automático con seguimientos
============================================================
Cada lead inscrito recorre los pasos activos de la secuencia:
  paso 1 (día 0)  primer correo: el mensaje de IA si existe; si no, tu
                  plantilla. Lleva el informe PDF adjunto si ya existe.
  paso 2 (día 3)  seguimiento, en el mismo hilo (Re: …)
  paso 3 (día 7)  último mensaje, en el mismo hilo
La secuencia de un lead SE DETIENE si responde, si rebota el correo o si
pide la baja (lo detecta respuestas.py).

Para cuidar la reputación del correo:
  · límite diario de envíos,
  · solo en horario laboral DEL PAÍS DEL LEAD (Madrid recibe a las 10:00 de
    Madrid) y, si se elige, solo de lunes a viernes,
  · pausa aleatoria entre correos,
  · nunca se escribe a direcciones o dominios de la lista de bajas.

Archivos del perfil: envios.json (estado por lead), secuencia.json (días
de cada paso), estado_envio.json (contador del día). La lista de bajas es
global: <datos>/bajas.json.
"""
import os
import re
import json
import random
import datetime
import threading

try:
    from zoneinfo import ZoneInfo
except ImportError:          # pragma: no cover
    ZoneInfo = None

ZONA_PAIS = {
    "CO": "America/Bogota", "PA": "America/Panama", "DO": "America/Santo_Domingo",
    "VE": "America/Caracas", "MX": "America/Mexico_City", "PE": "America/Lima",
    "EC": "America/Guayaquil", "CL": "America/Santiago", "AR": "America/Argentina/Buenos_Aires",
    "UY": "America/Montevideo", "PY": "America/Asuncion", "BO": "America/La_Paz",
    "CR": "America/Costa_Rica", "GT": "America/Guatemala", "SV": "America/El_Salvador",
    "HN": "America/Tegucigalpa", "NI": "America/Managua", "CU": "America/Havana",
    "PR": "America/Puerto_Rico", "US": "America/New_York", "CA": "America/Toronto",
    "BR": "America/Sao_Paulo",
    "ES": "Europe/Madrid", "PT": "Europe/Lisbon", "FR": "Europe/Paris", "IT": "Europe/Rome",
    "DE": "Europe/Berlin", "GB": "Europe/London", "IE": "Europe/Dublin",
    "NL": "Europe/Amsterdam", "BE": "Europe/Brussels", "LU": "Europe/Luxembourg",
    "CH": "Europe/Zurich", "AT": "Europe/Vienna", "DK": "Europe/Copenhagen",
    "SE": "Europe/Stockholm", "NO": "Europe/Oslo", "FI": "Europe/Helsinki",
    "PL": "Europe/Warsaw", "CZ": "Europe/Prague", "SK": "Europe/Bratislava",
    "HU": "Europe/Budapest", "RO": "Europe/Bucharest", "BG": "Europe/Sofia",
    "GR": "Europe/Athens", "HR": "Europe/Zagreb", "SI": "Europe/Ljubljana",
    "MT": "Europe/Malta", "CY": "Asia/Nicosia", "TR": "Europe/Istanbul",
    "EE": "Europe/Tallinn", "LV": "Europe/Riga", "LT": "Europe/Vilnius",
}
PASOS_DEFECTO = [{"dia": 0, "activo": True}, {"dia": 3, "activo": True},
                 {"dia": 7, "activo": True}]
ULTIMO_DEFECTO = {
    "email_ultimo_asunto": "",
    "email_ultimo_cuerpo": ("Hola {saludo},\n\nNo quiero llenar su bandeja: este es mi último "
                            "mensaje. Si en algún momento le interesa, me responde y lo "
                            "retomamos.\n\nGracias por su tiempo,\n{mi_nombre} · {mi_empresa}\n\n"
                            "Si prefiere no recibir más mensajes, responda «NO»."),
}
ESTADOS_FINALES = ("terminada", "respondio", "baja", "rebote", "error", "quitada")


def ahora_utc():
    return datetime.datetime.now(datetime.timezone.utc)


def _iso(dt):
    return dt.astimezone(datetime.timezone.utc).isoformat(timespec="seconds")


def _dt(s):
    try:
        return datetime.datetime.fromisoformat(s)
    except Exception:
        return ahora_utc()


def zona_de(lead):
    import telefonos
    iso = (lead.get("pais_tel") or telefonos.pais_de_texto(lead.get("zona", "")) or
           telefonos.PAIS_ACTUAL or "CO").upper()
    nombre = ZONA_PAIS.get(iso, "America/Bogota")
    try:
        return ZoneInfo(nombre) if ZoneInfo else datetime.timezone.utc
    except Exception:
        return datetime.timezone.utc


def en_horario(lead, c, momento=None):
    """¿Es horario laboral en el país del lead?"""
    local = (momento or ahora_utc()).astimezone(zona_de(lead))
    if c.get("solo_habiles", True) and local.weekday() >= 5:
        return False
    return int(c.get("hora_desde", 9)) <= local.hour < int(c.get("hora_hasta", 17))


# ------------------------------------------------------------
#  plantillas (mismas variables que en la app)
# ------------------------------------------------------------
def rellenar(txt, lead, mis, objetivo="servicios"):
    pila = (lead.get("decisor") or "").split("—")[0].strip().split(" ")[0] if \
        lead.get("decisor") else ""
    det = lead.get("detalle") or ("vimos que reciben huéspedes con mascotas"
                                  if objetivo == "aliados"
                                  else "estuvimos revisando su presencia en internet")
    rep = {
        "saludo": pila or lead.get("nombre", ""), "decisor": pila,
        "nombre": lead.get("nombre", ""), "zona": (lead.get("zona") or "").split(",")[0],
        "categoria": lead.get("categoria", ""), "detalle": det,
        "servicio": lead.get("servicio_sugerido") or "una página web profesional",
        "problema_web": (lead.get("problemas_web") or "").split(";")[0],
        "mascotas": lead.get("mascotas") or "aceptan mascotas", "web": lead.get("sitio_web", ""),
        "mi_nombre": mis.get("mi_nombre") or "", "mi_empresa": mis.get("mi_empresa") or "",
        "mi_web": mis.get("mi_web") or "", "mi_telefono": mis.get("mi_telefono") or "",
        "mi_descripcion": mis.get("mi_descripcion") or "", "mi_email": mis.get("mi_email") or "",
    }
    out = re.sub(r"\{(\w+)\}", lambda m: str(rep.get(m.group(1), m.group(0))), txt or "")
    out = re.sub(r"\s*\(\s*\)", "", out)
    out = re.sub(r" · (?=\n|$)", "", out)
    return out.replace("..", ".")


# ------------------------------------------------------------
#  bajas (global)
# ------------------------------------------------------------
def ruta_bajas(dir_datos):
    return os.path.join(dir_datos, "bajas.json")


def cargar_bajas(dir_datos):
    try:
        with open(ruta_bajas(dir_datos), encoding="utf-8") as f:
            d = json.load(f)
        return {"emails": [e.lower() for e in d.get("emails", [])],
                "dominios": [x.lower() for x in d.get("dominios", [])]}
    except Exception:
        return {"emails": [], "dominios": []}


def agregar_baja(dir_datos, valor):
    v = (valor or "").strip().lower()
    if not v:
        return cargar_bajas(dir_datos)
    b = cargar_bajas(dir_datos)
    # "@dominio.com" o "dominio.com" → todo el dominio; "nombre@dominio.com" → esa dirección
    clave = "emails" if ("@" in v and not v.startswith("@")) else "dominios"
    v = v.lstrip("@")
    if v not in b[clave]:
        b[clave].append(v)
    with open(ruta_bajas(dir_datos), "w", encoding="utf-8") as f:
        json.dump(b, f, ensure_ascii=False, indent=1)
    return b


def quitar_baja(dir_datos, valor):
    b = cargar_bajas(dir_datos)
    v = (valor or "").strip().lower().lstrip("@")
    for k in ("emails", "dominios"):
        b[k] = [x for x in b[k] if x != v]
    with open(ruta_bajas(dir_datos), "w", encoding="utf-8") as f:
        json.dump(b, f, ensure_ascii=False, indent=1)
    return b


def es_baja(bajas, correo):
    c = (correo or "").lower()
    return c in bajas["emails"] or c.split("@")[-1] in bajas["dominios"]


# ------------------------------------------------------------
#  inscripción
# ------------------------------------------------------------
def email_para(lead):
    e = lead.get("email_decisor") or (lead.get("email") or "").split(";")[0]
    return e.strip()


def inscribir(envios, leads, seguimiento, bajas):
    """Agrega leads a la secuencia. Devuelve {"agregados","sin_correo","ya","baja","etapa"}."""
    res = {"agregados": 0, "sin_correo": 0, "ya": 0, "baja": 0, "etapa": 0}
    ahora = ahora_utc()
    for i, l in enumerate(leads):
        u = l.get("url_maps")
        para = email_para(l)
        if not para or l.get("email_estado") in ("formato", "sin_mx"):
            res["sin_correo"] += 1
            continue
        if es_baja(bajas, para):
            res["baja"] += 1
            continue
        st = envios.get(u)
        if st and st.get("estado") not in ("quitada",):
            res["ya"] += 1
            continue
        if (seguimiento.get(u) or {}).get("etapa") in ("respondio", "acepto", "publicado",
                                                      "rechazo"):
            res["etapa"] += 1
            continue
        envios[u] = {"estado": "activa", "paso": 0, "email": para,
                     "inicio": _iso(ahora),
                     # escalonado: no todos a la vez
                     "proximo": _iso(ahora + datetime.timedelta(seconds=i * 5)),
                     "historial": [], "errores": 0}
        res["agregados"] += 1
    return res


# ------------------------------------------------------------
#  motor (hilo en segundo plano)
# ------------------------------------------------------------
class MotorEnvios:
    """Envía un correo por vez respetando límites, horario y pausas.

    ctx: objeto con métodos/atributos que entrega app_web:
      perfil (str), dir_perfil(), dir_datos(), leads_por_url(), mensajes(),
      ia(), informes(), seguimiento_set_etapa(url, etapa), objetivo(), log(texto)
    """

    def __init__(self, ctx, enviar_fn=None, revisar_fn=None, intervalo=20):
        self.ctx = ctx
        self.enviar_fn = enviar_fn
        self.revisar_fn = revisar_fn
        self.intervalo = intervalo
        self._stop = threading.Event()
        self._lock = threading.Lock()
        self.proximo_permitido = ahora_utc()
        self.ultima_revision = None
        self.rev = 0              # sube cada vez que cambia algo (la UI recarga)
        self.estado = {"activo": False, "hoy": 0, "limite": 0, "proximo": "", "msg": ""}
        self.hilo = None

    # ---- archivos ----
    def _ruta(self, nombre):
        return os.path.join(self.ctx.dir_perfil(), nombre)

    def cargar(self, nombre, defecto):
        try:
            with open(self._ruta(nombre), encoding="utf-8") as f:
                return json.load(f)
        except Exception:
            return defecto

    def guardar(self, nombre, datos):
        os.makedirs(self.ctx.dir_perfil(), exist_ok=True)
        tmp = self._ruta(nombre + ".tmp")
        with open(tmp, "w", encoding="utf-8") as f:
            json.dump(datos, f, ensure_ascii=False, indent=1)
        os.replace(tmp, self._ruta(nombre))

    def pasos(self):
        p = self.cargar("secuencia.json", {}).get("pasos") or PASOS_DEFECTO
        return [x for x in p if x.get("activo", True)]

    def contador(self):
        hoy = datetime.date.today().isoformat()
        c = self.cargar("estado_envio.json", {})
        return c.get("n", 0) if c.get("fecha") == hoy else 0

    def sumar(self):
        hoy = datetime.date.today().isoformat()
        n = self.contador() + 1
        self.guardar("estado_envio.json", {"fecha": hoy, "n": n})
        return n

    # ---- ciclo ----
    def iniciar(self):
        if self.hilo and self.hilo.is_alive():
            return
        self._stop.clear()
        self.hilo = threading.Thread(target=self._bucle, daemon=True)
        self.hilo.start()

    def detener(self):
        self._stop.set()

    def _bucle(self):
        while not self._stop.is_set():
            try:
                self.tick()
            except Exception as e:      # nunca se cae el hilo
                self.ctx.log(f"📨 Aviso del envío automático: {e}")
            self._stop.wait(self.intervalo)

    def tick(self, momento=None):
        import correo_envio as ce
        with self._lock:
            ahora = momento or ahora_utc()
            c = ce.cargar(self.ctx.dir_perfil())
            self.estado.update(activo=bool(c.get("envio_activo")) and ce.lista(c),
                               limite=int(c.get("limite_diario", 30)), hoy=self.contador())
            if not self.estado["activo"]:
                self.estado["msg"] = ("Envío automático apagado" if ce.lista(c)
                                      else "Configura tu correo en Ajustes")
                return None
            # respuestas cada 5 minutos
            if self.revisar_fn and (not self.ultima_revision or
                                    (ahora - self.ultima_revision).total_seconds() >= 300):
                self.ultima_revision = ahora
                try:
                    if self.revisar_fn(self, c):
                        self.rev += 1
                except Exception as e:
                    self.ctx.log(f"📥 No se pudieron revisar respuestas: {e}")
            if self.estado["hoy"] >= self.estado["limite"]:
                self.estado["msg"] = "Límite diario alcanzado"
                return None
            if ahora < self.proximo_permitido:
                self.estado["msg"] = "Pausa entre correos"
                return None
            return self._enviar_siguiente(c, ahora)

    def _enviar_siguiente(self, c, ahora):
        """Prepara (con candado), envía (sin candado: puede tardar) y guarda solo los
        cambios de ESE lead sobre el archivo recién leído, para no pisar lo que la
        interfaz haya hecho mientras tanto (inscribir, pausar, quitar…)."""
        import correo_envio as ce
        from perfiles import LOCK
        with LOCK:
            preparado = self._preparar(c, ahora)
        if not preparado:
            return None
        u, st, lead, msg, mid, asunto, adjunto, i, n_pasos, dias_sig = preparado
        enviar = self.enviar_fn or (lambda cfg, ms: ce.enviar(cfg, ms))
        try:
            errores = enviar(c, [msg])
        except Exception as e:
            errores = {0: str(e)[:200]}
        reg = {"paso": i, "fecha": _iso(ahora), "asunto": asunto, "message_id": mid,
               "adjunto": os.path.basename(adjunto) if adjunto else ""}
        with LOCK:
            envios = self.cargar("envios.json", {})
            st = envios.get(u)
            if st is None:                     # lo quitaron de la secuencia mientras se enviaba
                st = {"estado": "quitada", "historial": [], "email": msg["To"]}
                envios[u] = st
            if 0 in errores:
                reg.update(ok=False, error=errores[0])
                st.setdefault("historial", []).append(reg)
                st["errores"] = st.get("errores", 0) + 1
                if st.get("estado") == "activa":
                    if "rechazado" in errores[0] or st["errores"] >= 3:
                        st["estado"] = "error"
                    else:
                        st["proximo"] = _iso(ahora + datetime.timedelta(minutes=30))
                self.ctx.log(f"✗ 📨 {lead.get('nombre')}: {errores[0]}")
            else:
                reg["ok"] = True
                st.setdefault("historial", []).append(reg)
                st["paso"] = i + 1
                n = self.sumar()
                if st.get("estado") == "activa":
                    if dias_sig is not None:
                        base = _dt(st["inicio"]) + datetime.timedelta(days=dias_sig)
                        st["proximo"] = _iso(max(base, ahora + datetime.timedelta(hours=12)))
                    else:
                        st["estado"] = "terminada"
                self.ctx.seguimiento_set_etapa(u, "contactado" if i == 0 else "seguimiento")
                self.estado["hoy"] = n
                self.ctx.log(f"📨 {lead.get('nombre')}: paso {i + 1}/{n_pasos} enviado a "
                             f"{st.get('email')} ({n}/{c.get('limite_diario', 30)} hoy)")
            self.guardar("envios.json", envios)
        pausa = random.randint(int(c.get("pausa_min", 90)), int(c.get("pausa_max", 240)))
        self.proximo_permitido = ahora + datetime.timedelta(seconds=pausa)
        self.rev += 1
        return u

    def _preparar(self, c, ahora):
        """Elige el siguiente lead y arma su correo. None si no hay nada que enviar."""
        import correo_envio as ce
        envios = self.cargar("envios.json", {})
        leads = self.ctx.leads_por_url()
        pendientes = []
        for u, st in envios.items():
            if st.get("estado") != "activa" or _dt(st.get("proximo")) > ahora:
                continue
            l = leads.get(u)
            if not l or not en_horario(l, c, ahora):
                continue
            pendientes.append((_dt(st["proximo"]), u))
        if not pendientes:
            prox = [_dt(s["proximo"]) for s in envios.values() if s.get("estado") == "activa"]
            self.estado["proximo"] = _iso(min(prox)) if prox else ""
            self.estado["msg"] = ("Esperando horario laboral o próximo paso" if prox
                                  else "Sin correos pendientes")
            return None
        pendientes.sort()
        u = pendientes[0][1]
        st, lead = envios[u], leads[u]
        bajas = cargar_bajas(self.ctx.dir_datos())
        if es_baja(bajas, st["email"]) or not ce.email_valido(st["email"]):
            st["estado"] = "baja" if es_baja(bajas, st["email"]) else "error"
            self.guardar("envios.json", envios)
            self.rev += 1
            return None
        pasos = self.pasos()
        i = st.get("paso", 0)
        if i >= len(pasos):
            st["estado"] = "terminada"
            self.guardar("envios.json", envios)
            return None
        mis = self.ctx.mensajes()
        objetivo = self.ctx.objetivo()
        primero = next((h for h in st["historial"] if h.get("ok")), None)
        adjunto = None
        if i == 0:
            ia = (self.ctx.ia() or {}).get(u) or {}
            asunto = ia.get("asunto") or rellenar(mis.get("email_asunto"), lead, mis, objetivo)
            cuerpo = ia.get("correo") or rellenar(mis.get("email_cuerpo"), lead, mis, objetivo)
            if c.get("adjuntar_informe", True):
                adjunto = (self.ctx.informes() or {}).get(u)
        else:
            ultimo = i == len(pasos) - 1 and i >= 2
            k_as, k_cu = (("email_ultimo_asunto", "email_ultimo_cuerpo") if ultimo
                          else ("email_seg_asunto", "email_seg_cuerpo"))
            plantilla_as = mis.get(k_as) or ULTIMO_DEFECTO.get(k_as, "")
            plantilla_cu = mis.get(k_cu) or ULTIMO_DEFECTO.get(k_cu, "")
            asunto = rellenar(plantilla_as, lead, mis, objetivo).strip()
            if not asunto and primero:
                asunto = primero["asunto"]
            if primero and not asunto.lower().startswith("re:"):
                asunto = "Re: " + asunto
            cuerpo = rellenar(plantilla_cu, lead, mis, objetivo)
        ids = [h["message_id"] for h in st["historial"] if h.get("message_id")]
        msg, mid = ce.construir(c, st["email"], asunto, cuerpo, adjunto,
                                en_respuesta_a=ids[-1] if ids else "",
                                referencias=" ".join(ids[:-1]))
        dias_sig = int(pasos[i + 1].get("dia", 3)) if i + 1 < len(pasos) else None
        return u, dict(st), lead, msg, mid, msg["Subject"], adjunto, i, len(pasos), dias_sig
