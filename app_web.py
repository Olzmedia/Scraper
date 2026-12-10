"""
============================================================
 LEAD SCRAPER — App de escritorio con dashboard HTML
============================================================
Interfaz web moderna dentro de una ventana nativa (PyWebView).
Soporta múltiples PERFILES, panel con gráficas, exportador con ruta
configurable, y modo prudente / sesión persistente (anti-captcha).
"""
import os
import sys
import logging
import threading
import asyncio
import json
import datetime

import scraper_google_maps as motor
import perfiles as pf
import plantillas

try:
    from version import __version__ as VERSION
except Exception:
    VERSION = "dev"


def recurso(nombre):
    base = getattr(sys, "_MEIPASS", os.path.dirname(os.path.abspath(__file__)))
    return os.path.join(base, nombre)


class BufferLog(logging.Handler):
    def __init__(self, buffer):
        super().__init__()
        self.buffer = buffer

    def emit(self, record):
        self.buffer.append(self.format(record))


VISIBLES = ["nombre", "categoria", "score", "telefono", "whatsapp", "email",
            "sitio_web", "direccion", "zona", "fuente", "contactar_via", "mascotas",
            "gestor", "origen_contacto", "url_fuente", "servicio_sugerido", "oportunidad",
            "problemas_web", "puntaje_mascotas", "decisor", "email_decisor", "senales"]


def _stats_de(leads):
    total = len(leads)
    por_nicho, por_zona = {}, {}
    score = {"Alto (≥5)": 0, "Medio (3-5)": 0, "Bajo (<3)": 0}
    cob = {"WhatsApp": 0, "Email válido": 0, "Con web": 0, "Sin web": 0, "Teléfono": 0}
    for l in leads:
        n = l.get("_nicho") or l.get("categoria") or "otros"
        por_nicho[n] = por_nicho.get(n, 0) + 1
        z = l.get("zona") or "—"
        por_zona[z] = por_zona.get(z, 0) + 1
        try:
            sc = float(l.get("score") or 0)
        except Exception:
            sc = 0
        score["Alto (≥5)" if sc >= 5 else "Medio (3-5)" if sc >= 3 else "Bajo (<3)"] += 1
        if l.get("telefono"): cob["Teléfono"] += 1
        if l.get("whatsapp"): cob["WhatsApp"] += 1
        if l.get("email_estado") == "válido": cob["Email válido"] += 1
        if l.get("sin_web"): cob["Sin web"] += 1
        else: cob["Con web"] += 1
    return {"total": total, "por_nicho": por_nicho, "por_zona": por_zona,
            "score": score, "cobertura": cob}


class Api:
    def __init__(self):
        self.log_lines = []
        self.leads = []
        self.corriendo = False
        self.hilo = None
        self.cfg_actual = None
        self._configurar_logging()
        # asegurar al menos un perfil
        if not pf.listar():
            pf.crear("Predeterminado")
        self.perfil = pf.listar()[0]
        self.leads = pf.cargar_leads(self.perfil)
        # envío automático de correos (hilo en segundo plano; se activa en Ajustes)
        import secuencias
        import respuestas
        self.motor_envios = secuencias.MotorEnvios(_CtxEnvios(self),
                                                   revisar_fn=respuestas.revisar)
        self.motor_envios.iniciar()

    def _configurar_logging(self):
        h = BufferLog(self.log_lines)
        h.setFormatter(logging.Formatter("%(message)s"))
        lg = logging.getLogger("scraper")
        lg.setLevel(logging.INFO)
        lg.addHandler(h)
        try:
            fh = logging.FileHandler(
                os.path.join(motor.dir_datos(), "scraper.log"), encoding="utf-8")
            fh.setFormatter(logging.Formatter("%(asctime)s  %(message)s"))
            lg.addHandler(fh)
        except Exception:
            pass

    # ---------- info / perfiles ----------
    def info(self):
        cfg = pf.cargar_config(self.perfil)
        return {
            "version": VERSION,
            "navegador": motor.navegador_instalado(),
            "perfiles": pf.listar(),
            "perfil": self.perfil,
            "config": cfg,
            "export_dir": cfg.get("_export_dir", ""),
            "tema": pf.cargar_tema(self.perfil),
            "foto": pf.cargar_foto(self.perfil),
        }

    def seleccionar_perfil(self, nombre):
        if nombre in pf.listar():
            self.perfil = nombre
            self.leads = pf.cargar_leads(nombre)
        c = pf.cargar_config(self.perfil)
        return {"config": c, "leads": list(self.leads),
                "export_dir": c.get("_export_dir", ""),
                "tema": pf.cargar_tema(self.perfil),
                "foto": pf.cargar_foto(self.perfil)}

    def crear_perfil(self, nombre):
        try:
            n = pf.crear(nombre)
            self.perfil = n
            self.leads = []
            return {"ok": True, "perfiles": pf.listar(), "perfil": n}
        except ValueError as e:
            return {"error": str(e)}

    def renombrar_perfil(self, nuevo):
        try:
            n = pf.renombrar(self.perfil, nuevo)
            self.perfil = n
            return {"ok": True, "perfiles": pf.listar(), "perfil": n}
        except ValueError as e:
            return {"error": str(e)}

    def borrar_perfil(self):
        pf.borrar_perfil(self.perfil)
        if not pf.listar():
            pf.crear("Predeterminado")
        self.perfil = pf.listar()[0]
        self.leads = pf.cargar_leads(self.perfil)
        return {"ok": True, "perfiles": pf.listar(), "perfil": self.perfil}

    def borrar_leads(self):
        pf.borrar_leads(self.perfil)
        self.leads = []
        self.log_lines.append(f"Leads del perfil '{self.perfil}' borrados.")
        return {"ok": True}

    def guardar_config(self, c):
        actual = pf.cargar_config(self.perfil)
        actual.update(c or {})
        pf.guardar_config(self.perfil, actual)
        return {"ok": True}

    # ---------- diálogos ----------
    def elegir_carpeta(self):
        try:
            import webview
            r = webview.windows[0].create_file_dialog(webview.FOLDER_DIALOG)
            if r:
                d = r[0] if isinstance(r, (list, tuple)) else r
                self.guardar_config({"_export_dir": d})
                return d
        except Exception:
            pass
        return None

    # ---------- navegador ----------
    def instalar_navegador(self):
        def tarea():
            try:
                motor.instalar_navegador(self.log_lines.append)
            except Exception as e:
                self.log_lines.append(f"Error instalando navegador: {e}")
        threading.Thread(target=tarea, daemon=True).start()
        return {"ok": True}

    # ---------- construir cfg del motor ----------
    def _construir_cfg(self, c):
        fuente = c.get("fuente") or "google_maps"
        if fuente in ("booking", "airbnb"):
            destinos = [d.strip() for d in (c.get("destinos_txt") or "").splitlines()
                        if d.strip()]
            if not destinos:
                raise ValueError("Agrega al menos un destino (ej: Santo Domingo, "
                                 "República Dominicana).")
            busqueda = {"fuente": fuente, "destinos": destinos, "nichos": [],
                        "zonas": [], "grilla": {"usar": False},
                        "target_por_nicho": int(c.get("target", 50)),
                        "solo_mascotas": bool(c.get("solo_mascotas", True)),
                        "airbnb_min_anuncios": int(c.get("min_anuncios", 3) or 0)}
        elif fuente in ("directorios", "redes"):
            nichos = [n for n in c.get("nichos", []) if n.strip()]
            ciudades = [x.strip() for x in (c.get("ciudades_txt") or "").splitlines()
                        if x.strip()]
            portales = [x.strip() for x in (c.get("portales_txt") or "").splitlines()
                        if x.strip()]
            if not nichos:
                raise ValueError("Agrega al menos un nicho.")
            if not ciudades:
                raise ValueError("Agrega al menos una ciudad (ej: Bogotá, Colombia).")
            busqueda = {"fuente": fuente, "nichos": nichos, "ciudades": ciudades,
                        "portales": portales, "zonas": [], "grilla": {"usar": False},
                        "target_por_nicho": int(c.get("target", 50)),
                        "redes": [r for r, on in (("instagram", c.get("red_ig", True)),
                                                  ("facebook", c.get("red_fb", True))) if on]
                        or ["instagram"]}
        else:
            nichos = [n for n in c.get("nichos", []) if n.strip()]
            if not nichos:
                raise ValueError("Agrega al menos un nicho.")
            busqueda = {"fuente": "google_maps", "nichos": nichos,
                        "zoom": c.get("zoom", "14z"),
                        "subdividir": bool(c.get("subdividir", True)),
                        "target_por_nicho": int(c.get("target", 100))}
        objetivo = {"olz": "servicios", "colabella": "aliados"}.get(
            c.get("objetivo") or "", c.get("objetivo") or "general")
        busqueda["objetivo"] = objetivo
        if c.get("pais_tel"):
            busqueda["pais"] = c["pais_tel"]   # si no, se deduce de zonas/ciudades
        if busqueda["fuente"] != "google_maps":
            pass  # destinos / ciudades ya definidos arriba
        elif c.get("usar_grilla"):
            busqueda["grilla"] = {"usar": True,
                                  "centro_lat": float(c["clat"]),
                                  "centro_lng": float(c["clng"]),
                                  "radio_km": float(c["radio"]),
                                  "filas": int(c["malla"]), "columnas": int(c["malla"])}
            busqueda["zonas"] = []
        else:
            zonas = []
            for l in (c.get("zonas_txt") or "").splitlines():
                l = l.strip()
                if not l:
                    continue
                p = [x.strip() for x in l.split(",")]
                if len(p) < 3:
                    raise ValueError(f"Zona mal escrita: '{l}' (usa: Nombre, lat, lng)")
                zonas.append({"nombre": p[0], "lat": float(p[1]), "lng": float(p[2])})
            if not zonas:
                raise ValueError("Agrega al menos una zona o activa la cuadrícula.")
            busqueda["zonas"] = zonas
            busqueda["grilla"] = {"usar": False}

        user_dir = os.path.join(pf.ruta_perfil(self.perfil), "navegador") \
            if c.get("sesion_persistente", True) else None
        return {
            "busqueda": busqueda,
            "rendimiento": {"concurrencia": int(c.get("conc", 2)),
                            "headless": False, "reintentos": 3,
                            "descanso_cada": 25 if c.get("modo_prudente") else 40,
                            "enfriamiento_seg": 180,
                            "modo_prudente": bool(c.get("modo_prudente", False)),
                            "modo_prueba": bool(c.get("modo_prueba", False)),
                            "user_data_dir": user_dir},
            "extraccion": {"extraer_email": bool(c.get("email", True)),
                           "extraer_redes": bool(c.get("redes", True)),
                           "buscar_en_maps": bool(c.get("buscar_maps", True)),
                           "busqueda_web": bool(c.get("busqueda_web", True)),
                           "auditar_web": bool(c.get("auditar_web", objetivo == "servicios")),
                           "buscar_decisor": bool(c.get("buscar_decisor", objetivo == "servicios")),
                           "buscar_vacantes": bool(c.get("buscar_vacantes", False)),
                           "timeout_web_seg": 10},
            "salida": {"archivo_excel": pf.ruta_excel(self.perfil),
                       "carpeta_temp": pf.carpeta_temp(self.perfil)},
        }

    def iniciar(self, c):
        if self.corriendo:
            return {"error": "Ya hay un proceso en curso."}
        if not motor.navegador_instalado():
            return {"error": "Primero instala el navegador."}
        try:
            cfg = self._construir_cfg(c)
        except (ValueError, KeyError, TypeError) as e:
            return {"error": str(e)}
        # guardar la config en el perfil
        self.guardar_config(c)
        self.cfg_actual = cfg
        self.leads = pf.cargar_leads(self.perfil)  # conserva lo previo + suma nuevos
        self.log_lines.clear()
        motor.PARAR.clear()
        motor.ON_LEAD = self.leads.append
        self.corriendo = True

        def tarea():
            try:
                asyncio.run(motor.run(cfg))
            except Exception as e:
                self.log_lines.append(f"ERROR: {e}")
            finally:
                self.corriendo = False
                motor.ON_LEAD = None

        self.hilo = threading.Thread(target=tarea, daemon=True)
        self.hilo.start()
        return {"ok": True}

    def probar_fuente(self, c):
        """Prueba corta contra el sitio real; escribe el resultado en el Registro."""
        if self.corriendo:
            return {"error": "Ya hay un proceso en curso."}
        if not motor.navegador_instalado():
            return {"error": "Primero instala el navegador."}
        try:
            cfg = self._construir_cfg(c)
        except (ValueError, KeyError, TypeError) as e:
            return {"error": str(e)}
        cfg["rendimiento"]["diagnostico"] = True
        cfg["rendimiento"]["concurrencia"] = 1
        self.log_lines.clear()
        motor.PARAR.clear()
        motor.ON_LEAD = None
        self.corriendo = True

        def tarea():
            try:
                asyncio.run(motor.run(cfg))
            except Exception as e:
                self.log_lines.append(f"ERROR: {e}")
            finally:
                self.corriendo = False

        self.hilo = threading.Thread(target=tarea, daemon=True)
        self.hilo.start()
        return {"ok": True}

    def detener(self):
        motor.PARAR.set()
        self.log_lines.append("Deteniendo…")
        return {"ok": True}

    def estado(self):
        return {"corriendo": self.corriendo, "log": list(self.log_lines),
                "leads": list(self.leads), "navegador": motor.navegador_instalado()}

    def estado_ligero(self):
        """Solo contadores — mucho más liviano para el refresco cada segundo."""
        return {"corriendo": self.corriendo, "n_leads": len(self.leads),
                "n_log": len(self.log_lines), "navegador": motor.navegador_instalado(),
                "tarea": dict(getattr(self, "tarea", {}) or {}),
                "envio": dict(self.motor_envios.estado, rev=self.motor_envios.rev)}

    def log_desde(self, idx):
        try:
            return list(self.log_lines[int(idx):])
        except Exception:
            return []

    def leads_get(self):
        return list(self.leads)

    def estadisticas(self):
        return _stats_de(self.leads)

    # ---------- plantillas de nichos ----------
    def plantillas_categorias(self):
        return plantillas.categorias()

    def plantilla_nichos(self, categoria):
        return plantillas.nichos_de(categoria)

    # ---------- tema y foto por perfil ----------
    def guardar_tema(self, tema):
        pf.guardar_tema(self.perfil, tema or {})
        return {"ok": True}

    # ---------- hoja editable ----------
    def hoja_get(self):
        h = pf.cargar_hoja(self.perfil)
        return {"ediciones": h["ediciones"], "columnas": h["columnas"],
                "eliminados": h["eliminados"]}

    def hoja_guardar(self, hoja):
        pf.guardar_hoja(self.perfil, hoja or {})
        return {"ok": True}

    def hoja_exportar(self, ruta=None):
        destino = (ruta or pf.cargar_config(self.perfil).get("_export_dir")
                   or pf.ruta_perfil(self.perfil))
        try:
            arch = pf.exportar_hoja(self.perfil, destino, VISIBLES)
            return {"ok": True, "ruta": arch}
        except Exception as e:
            self.log_lines.append(f"Error al exportar hoja: {e}")
            return {"ok": False}

    # ---------- contactados ----------
    def contactados_get(self):
        try:
            return pf.cargar_contactados(self.perfil)
        except Exception:
            return []

    def contactados_set(self, lista):
        try:
            pf.guardar_contactados(self.perfil, lista or [])
        except Exception:
            pass
        return {"ok": True}

    # ================= IA, informes PDF y logo =================
    def _ruta_ia(self):
        return os.path.join(motor.dir_datos(), "ia.json")

    def ia_config_get(self):
        c = self._ia_conf()
        import ia_mensajes
        return {"tiene_clave": bool(c.get("clave")), "clave_fin": (c.get("clave") or "")[-4:],
                "modelo": c.get("modelo") or ia_mensajes.MODELO_DEFECTO,
                "idioma": c.get("idioma", ""), "modelos": ia_mensajes.MODELOS}

    def ia_config_set(self, c):
        try:
            with open(self._ruta_ia(), encoding="utf-8") as f:
                actual = json.load(f)
        except Exception:
            actual = {}
        for k in ("modelo", "idioma"):
            if k in c:
                actual[k] = c[k]
        if c.get("clave") is not None and c.get("clave") != "":
            import correo_envio as ce
            actual["clave_cifrada"] = ce.cifrar(c["clave"].strip())   # DPAPI en Windows
            actual.pop("clave", None)
        if c.get("borrar_clave"):
            actual.pop("clave", None)
            actual.pop("clave_cifrada", None)
        with open(self._ruta_ia(), "w", encoding="utf-8") as f:
            json.dump(actual, f)
        return self.ia_config_get()

    def _ia_conf(self):
        """Configuración de IA con la clave ya descifrada (solo en memoria)."""
        try:
            with open(self._ruta_ia(), encoding="utf-8") as f:
                c = json.load(f)
        except Exception:
            return {}
        if c.get("clave") and not c.get("clave_cifrada"):
            # migración: versiones anteriores la guardaban en texto plano
            self.ia_config_set({"clave": c["clave"]})
            return self._ia_conf()
        if c.get("clave_cifrada"):
            import correo_envio as ce
            try:
                c["clave"] = ce.descifrar(c["clave_cifrada"])
            except Exception:
                c["clave"] = ""   # otro usuario/equipo: hay que volver a escribirla
        return c

    def ia_probar(self):
        import httpx
        import ia_mensajes
        c = self._ia_conf()
        if not c.get("clave"):
            return {"ok": False, "msg": "Primero escribe tu clave de API."}

        async def t():
            async with httpx.AsyncClient() as cl:
                return await ia_mensajes.probar(cl, c["clave"], c.get("modelo"))
        ok, msg = asyncio.run(t())
        return {"ok": ok, "msg": msg}

    def ia_get(self):
        return pf.cargar_json(self.perfil, "mensajes_ia.json")

    def ia_set(self, url, obj):
        pf.actualizar_json(self.perfil, "mensajes_ia.json",
                           lambda d: d.__setitem__(url, obj) if obj else d.pop(url, None))
        return {"ok": True}

    def informes_get(self):
        return pf.cargar_json(self.perfil, "informes.json")

    def logo_set(self, data_url):
        p = pf.ruta_perfil(self.perfil)
        os.makedirs(p, exist_ok=True)
        with open(os.path.join(p, "logo.txt"), "w", encoding="utf-8") as f:
            f.write(data_url or "")
        return {"ok": True}

    def logo_get(self):
        try:
            with open(os.path.join(pf.ruta_perfil(self.perfil), "logo.txt"), encoding="utf-8") as f:
                return f.read()
        except Exception:
            return ""

    def _leads_por_url(self, urls):
        todos = {l.get("url_maps"): l for l in (self.leads or pf.cargar_leads(self.perfil))}
        return [todos[u] for u in urls if u in todos]

    def _tarea_ocupada(self):
        return self.corriendo or (getattr(self, "tarea", None) or {}).get("activa")

    def ia_generar(self, urls, objetivo="servicios"):
        """Redacta mensajes con IA para varios leads, en segundo plano."""
        conf = self._ia_conf()
        if not conf.get("clave"):
            return {"error": "Primero escribe tu clave de API en Ajustes → IA."}
        if self._tarea_ocupada():
            return {"error": "Ya hay un proceso en curso."}
        leads = self._leads_por_url(urls)[:200]
        if not leads:
            return {"error": "No hay leads para procesar."}
        mis = pf.cargar_mensajes(self.perfil)
        informes = pf.cargar_json(self.perfil, "informes.json")
        self.tarea = {"activa": True, "tipo": "ia", "hecho": 0, "total": len(leads)}

        def trabajo():
            import httpx
            import ia_mensajes

            async def todo():
                sem = asyncio.Semaphore(3)
                async with httpx.AsyncClient() as cl:
                    async def uno(l):
                        async with sem:
                            u = l.get("url_maps")
                            try:
                                m = await ia_mensajes.redactar(
                                    cl, conf["clave"], l, mis, objetivo, conf.get("modelo"),
                                    conf.get("idioma", ""), con_informe=u in informes)
                                m["fecha"] = datetime.datetime.now().strftime("%Y-%m-%d %H:%M")
                                pf.actualizar_json(self.perfil, "mensajes_ia.json",
                                                   lambda d, u=u, m=m: d.__setitem__(u, m))
                                self.log_lines.append(f"✨ {l.get('nombre')}: mensaje listo "
                                                      f"({m['idioma']})")
                            except PermissionError as e:
                                self.log_lines.append(f"✗ IA: {e}")
                                motor.PARAR.set()
                            except Exception as e:
                                self.log_lines.append(f"✗ IA {l.get('nombre')}: {e}")
                            finally:
                                self.tarea["hecho"] += 1
                    await asyncio.gather(*[uno(l) for l in leads])
            try:
                motor.PARAR.clear()
                asyncio.run(todo())
            finally:
                self.tarea["activa"] = False
                self.log_lines.append(f"✨ Mensajes con IA terminados ({self.tarea['hecho']}"
                                      f"/{self.tarea['total']}).")
        threading.Thread(target=trabajo, daemon=True).start()
        return {"ok": True, "total": len(leads)}

    def informes_generar(self, urls, capturas=True):
        """Crea los PDF de diagnóstico de varios leads, en segundo plano."""
        if self._tarea_ocupada():
            return {"error": "Ya hay un proceso en curso."}
        leads = self._leads_por_url(urls)[:200]
        if not leads:
            return {"error": "No hay leads para procesar."}
        mis = dict(pf.cargar_mensajes(self.perfil), mi_logo=self.logo_get())
        destino = os.path.join(pf.cargar_config(self.perfil).get("_export_dir") or
                               pf.ruta_perfil(self.perfil), "informes")
        os.makedirs(destino, exist_ok=True)
        self.tarea = {"activa": True, "tipo": "informes", "hecho": 0, "total": len(leads),
                      "carpeta": destino}

        def trabajo():
            import httpx
            import auditoria_web
            import informe_pdf
            import capturas as cap

            async def todo():
                navegador = pw = None
                if capturas and motor.navegador_instalado():
                    try:
                        from playwright.async_api import async_playwright
                        pw = await async_playwright().start()
                        navegador = await pw.chromium.launch(headless=True)
                    except Exception as e:
                        self.log_lines.append(f"(sin capturas: {e})")
                async with httpx.AsyncClient(headers={"User-Agent": motor.USER_AGENT},
                                             verify=False) as cl:
                    for l in leads:
                        if motor.PARAR.is_set():
                            break
                        lead = dict(l)
                        try:
                            # auditoría fresca (sirve también para leads de antes de la v5.5)
                            a = await auditoria_web.auditar(cl, lead.get("sitio_web", ""),
                                                            lead.get("categoria", ""))
                            a.pop("_senales_web", None)
                            lead.update(a)
                            esc = cel = None
                            if navegador and lead.get("sitio_web") and \
                                    "no carga" not in lead.get("problemas_web", ""):
                                esc, cel = await cap.capturar(lead["sitio_web"], navegador)
                            ruta = os.path.join(destino, informe_pdf.nombre_archivo(lead))
                            informe_pdf.generar(lead, mis, ruta, esc, cel)
                            pf.actualizar_json(self.perfil, "informes.json",
                                               lambda d, k=lead.get("url_maps"), r=ruta:
                                               d.__setitem__(k, r))
                            self.log_lines.append(f"📄 {lead.get('nombre')}: informe listo")
                        except Exception as e:
                            self.log_lines.append(f"✗ Informe {lead.get('nombre')}: {e}")
                        finally:
                            self.tarea["hecho"] += 1
                if navegador:
                    await navegador.close()
                if pw:
                    await pw.stop()
            try:
                motor.PARAR.clear()
                asyncio.run(todo())
            finally:
                self.tarea["activa"] = False
                self.log_lines.append(f"📄 Informes terminados en: {destino}")
                self.abrir_ruta(destino)
        threading.Thread(target=trabajo, daemon=True).start()
        return {"ok": True, "total": len(leads), "carpeta": destino}

    def abrir_ruta(self, ruta):
        try:
            if os.name == "nt":
                os.startfile(ruta)  # noqa
            return {"ok": True}
        except Exception:
            return {"ok": False}

    # ---------- países (para la lista "País de los números sin código") ----------
    def paises(self):
        import telefonos
        return sorted(([iso, n, telefonos.bandera(iso)] for iso, n in
                       telefonos.NOMBRE_PAIS.items()), key=lambda x: x[1])

    # ---------- seguimiento por etapas ----------
    def seguimiento_get(self):
        try:
            return pf.cargar_seguimiento(self.perfil)
        except Exception:
            return {}

    def seguimiento_actualizar(self, url, obj):
        """Guarda la etapa de UN lead sin pisar los cambios del envío automático."""
        with pf.LOCK:
            seg = pf.cargar_seguimiento(self.perfil)
            if obj:
                seg[url] = obj
            else:
                seg.pop(url, None)
            pf.guardar_seguimiento(self.perfil, seg)
        return {"ok": True}

    def seguimiento_etapa(self, url, etapa):
        with pf.LOCK:
            self._seguimiento_etapa(url, etapa)

    def _seguimiento_etapa(self, url, etapa):
        seg = pf.cargar_seguimiento(self.perfil)
        s = seg.get(url) or {"historial": []}
        actual = s.get("etapa", "por_contactar")
        # el envío automático no retrocede etapas más avanzadas
        orden = ["por_contactar", "contactado", "seguimiento", "respondio", "acepto",
                 "publicado", "rechazo"]
        if etapa in ("contactado", "seguimiento") and actual in orden and \
                orden.index(actual) > orden.index(etapa):
            return
        ahora = datetime.datetime.now().strftime("%Y-%m-%dT%H:%M")
        s.setdefault("historial", []).append({"etapa": etapa, "fecha": ahora})
        s.update(etapa=etapa, fecha=ahora)
        seg[url] = s
        pf.guardar_seguimiento(self.perfil, seg)

    # ================= correo, secuencias, bajas =================
    def correo_get(self):
        import correo_envio as ce
        return ce.publico(ce.cargar(pf.ruta_perfil(self.perfil)))

    def correo_set(self, c):
        import correo_envio as ce
        return ce.publico(ce.guardar(pf.ruta_perfil(self.perfil), c or {}))

    def correo_probar(self):
        import correo_envio as ce
        c = ce.cargar(pf.ruta_perfil(self.perfil))
        if not ce.lista(c):
            return {"ok": False, "msg": "Completa correo, servidor y contraseña de aplicación."}
        ok_s, ok_i, msg = ce.probar(c)
        return {"ok": ok_s, "imap": ok_i, "msg": msg}

    def correo_prueba(self):
        """Se envía a sí mismo el primer correo de un lead de ejemplo."""
        import correo_envio as ce
        import secuencias as sq
        c = ce.cargar(pf.ruta_perfil(self.perfil))
        if not ce.lista(c):
            return {"ok": False, "msg": "Primero configura tu correo."}
        mis = pf.cargar_mensajes(self.perfil)
        ejemplo = next((l for l in self.leads if l.get("nombre")), {"nombre": "Negocio de ejemplo"})
        ia = pf.cargar_json(self.perfil, "mensajes_ia.json").get(ejemplo.get("url_maps"), {})
        asunto = ia.get("asunto") or sq.rellenar(mis.get("email_asunto"), ejemplo, mis)
        cuerpo = ia.get("correo") or sq.rellenar(mis.get("email_cuerpo"), ejemplo, mis)
        m, _ = ce.construir(c, c["email"], "[PRUEBA] " + asunto,
                            f"(Así lo recibiría «{ejemplo.get('nombre')}»)\n\n" + cuerpo)
        try:
            err = ce.enviar(c, [m])
        except Exception as e:
            return {"ok": False, "msg": str(e)}
        return {"ok": not err, "msg": err.get(0, f"Enviado a {c['email']}: revisa tu bandeja.")}

    def secuencia_get(self):
        import secuencias as sq
        d = pf.cargar_json(self.perfil, "secuencia.json")
        mis = pf.cargar_mensajes(self.perfil)
        return {"pasos": d.get("pasos") or sq.PASOS_DEFECTO,
                "email_ultimo_asunto": mis.get("email_ultimo_asunto",
                                               sq.ULTIMO_DEFECTO["email_ultimo_asunto"]),
                "email_ultimo_cuerpo": mis.get("email_ultimo_cuerpo",
                                               sq.ULTIMO_DEFECTO["email_ultimo_cuerpo"])}

    def secuencia_set(self, d):
        pf.guardar_json(self.perfil, "secuencia.json", {"pasos": d.get("pasos") or []})
        mis = pf.cargar_mensajes(self.perfil)
        for k in ("email_ultimo_asunto", "email_ultimo_cuerpo"):
            if k in d:
                mis[k] = d[k]
        pf.guardar_mensajes(self.perfil, mis)
        return {"ok": True}

    def envios_get(self):
        return pf.cargar_json(self.perfil, "envios.json")

    def inscribir(self, urls):
        import secuencias as sq
        leads, seg = self._leads_por_url(urls), pf.cargar_seguimiento(self.perfil)
        bajas = sq.cargar_bajas(motor.dir_datos())
        res = pf.actualizar_json(self.perfil, "envios.json",
                                 lambda envios: sq.inscribir(envios, leads, seg, bajas))
        self.motor_envios.rev += 1
        return res

    def envio_accion(self, url, accion):
        def aplicar(envios):
            st = envios.get(url)
            if not st:
                return False
            if accion == "pausar" and st.get("estado") == "activa":
                st["estado"] = "pausada"
            elif accion == "reanudar" and st.get("estado") == "pausada":
                st["estado"] = "activa"
            elif accion == "quitar":
                envios.pop(url, None)
            return True
        ok = pf.actualizar_json(self.perfil, "envios.json", aplicar)
        self.motor_envios.rev += 1
        return {"ok": ok}

    def envio_activar(self, activo):
        import correo_envio as ce
        c = ce.guardar(pf.ruta_perfil(self.perfil), {"envio_activo": bool(activo)})
        self.motor_envios.proximo_permitido = secuencias_ahora()
        threading.Thread(target=self.motor_envios.tick, daemon=True).start()
        return ce.publico(c)

    def revisar_respuestas(self):
        import correo_envio as ce
        import respuestas
        c = ce.cargar(pf.ruta_perfil(self.perfil))
        if not ce.lista(c):
            return {"ok": False, "msg": "Primero configura tu correo."}
        try:
            cambios = respuestas.revisar(self.motor_envios, c)
            if cambios:
                self.motor_envios.rev += 1
            return {"ok": True, "msg": "Hay respuestas nuevas." if cambios else
                    "Sin respuestas nuevas."}
        except Exception as e:
            return {"ok": False, "msg": f"No se pudo leer la bandeja: {e}"}

    def bajas_get(self):
        import secuencias as sq
        return sq.cargar_bajas(motor.dir_datos())

    def bajas_agregar(self, valor):
        import secuencias as sq
        return sq.agregar_baja(motor.dir_datos(), valor)

    def bajas_quitar(self, valor):
        import secuencias as sq
        return sq.quitar_baja(motor.dir_datos(), valor)

    def seguimiento_set(self, seg):
        try:
            with pf.LOCK:
                pf.guardar_seguimiento(self.perfil, seg or {})
        except Exception as e:
            self.log_lines.append(f"No se pudo guardar el seguimiento: {e}")
            return {"ok": False}
        return {"ok": True}

    # ---------- plantillas de mensaje ----------
    def mensajes_get(self):
        try:
            return pf.cargar_mensajes(self.perfil)
        except Exception:
            return {}

    def mensajes_set(self, msjs):
        try:
            pf.guardar_mensajes(self.perfil, msjs or {})
        except Exception:
            pass
        return {"ok": True}

    # ---------- estado de contacto por canal ----------
    def enviados_get(self):
        try:
            return pf.cargar_enviados(self.perfil)
        except Exception:
            return {"wa": [], "email": []}

    def enviados_set(self, datos):
        try:
            pf.guardar_enviados(self.perfil, datos or {"wa": [], "email": []})
        except Exception:
            pass
        return {"ok": True}

    def guardar_foto(self, data_url):
        pf.guardar_foto(self.perfil, data_url or "")
        return {"ok": True}

    def quitar_foto(self):
        pf.quitar_foto(self.perfil)
        return {"ok": True}

    # ---------- exportar ----------
    def _hoja_seguimiento(self, archivo):
        """Agrega al Excel una hoja con la etapa y el permiso de cada lead."""
        from openpyxl import load_workbook
        from openpyxl.styles import Font, PatternFill
        seg = pf.cargar_seguimiento(self.perfil)
        leads = {l.get("url_maps"): l for l in pf.cargar_leads(self.perfil)}
        wb = load_workbook(archivo)
        ws = wb.create_sheet("Seguimiento", 1)
        cab = ["Nombre", "Fuente", "Zona", "Etapa", "Fecha etapa", "Permiso: fecha",
               "Permiso: canal", "Permiso: persona", "Nota", "Teléfono", "WhatsApp", "Email"]
        ws.append(cab)
        for c in ws[1]:
            c.font = Font(bold=True, color="0A0B0F")
            c.fill = PatternFill("solid", fgColor="F6C200")
        for url, l in leads.items():
            s = seg.get(url, {})
            p = s.get("permiso") or {}
            ws.append([l.get("nombre", ""), l.get("fuente", "") or "Google Maps",
                       l.get("zona", ""), _etiqueta_etapa(s.get("etapa")),
                       s.get("fecha", ""), p.get("fecha", ""), p.get("canal", ""),
                       p.get("persona", ""), p.get("nota", ""), l.get("telefono", ""),
                       l.get("whatsapp", ""), l.get("email", "")])
        for col, w in zip("ABCDEFGHIJKL", (34, 12, 18, 18, 17, 17, 14, 20, 36, 18, 18, 30)):
            ws.column_dimensions[col].width = w
        ws.freeze_panes = "A2"
        wb.save(archivo)

    def exportar(self, ruta=None):
        tmp = pf.carpeta_temp(self.perfil)
        if not os.path.isdir(tmp) or not os.listdir(tmp):
            return {"ok": False}
        destino_dir = (ruta or pf.cargar_config(self.perfil).get("_export_dir") or
                       pf.ruta_perfil(self.perfil))
        os.makedirs(destino_dir, exist_ok=True)
        archivo = os.path.join(destino_dir, f"leads_{pf._slug(self.perfil)}.xlsx")
        try:
            motor.construir_excel(tmp, archivo)
            self._hoja_seguimiento(archivo)
            return {"ok": True, "ruta": archivo}
        except Exception as e:
            self.log_lines.append(f"Error al exportar: {e}")
            return {"ok": False}


def secuencias_ahora():
    import secuencias
    return secuencias.ahora_utc()


class _CtxEnvios:
    """Lo que el motor de envíos necesita de la app (siempre el perfil actual)."""

    def __init__(self, api):
        self.api = api

    def dir_perfil(self):
        return pf.ruta_perfil(self.api.perfil)

    def dir_datos(self):
        return motor.dir_datos()

    def leads_por_url(self):
        return {l.get("url_maps"): l for l in (self.api.leads or [])}

    def mensajes(self):
        return pf.cargar_mensajes(self.api.perfil)

    def ia(self):
        return pf.cargar_json(self.api.perfil, "mensajes_ia.json")

    def ia_conf(self):
        return self.api._ia_conf()

    def informes(self):
        return pf.cargar_json(self.api.perfil, "informes.json")

    def objetivo(self):
        return pf.cargar_config(self.api.perfil).get("objetivo") or "servicios"

    def seguimiento_set_etapa(self, url, etapa):
        self.api.seguimiento_etapa(url, etapa)

    def log(self, texto):
        self.api.log_lines.append(texto)


def _etiqueta_etapa(e):
    return {"por_contactar": "Por contactar", "contactado": "Contactado",
            "seguimiento": "Seguimiento enviado", "respondio": "Respondió",
            "acepto": "Aceptó", "publicado": "Publicado",
            "rechazo": "Rechazó"}.get(e or "por_contactar", e)


def main():
    import webview
    api = Api()
    webview.create_window(
        f"Lead Scraper  ·  v{VERSION}",
        url=recurso(os.path.join("web", "index.html")),
        js_api=api, width=1240, height=800, min_size=(1040, 680),
        background_color="#0b0f1a")
    webview.start()


if __name__ == "__main__":
    # IMPORTANTE: evita que el .exe se relance a sí mismo en bucle
    import multiprocessing
    multiprocessing.freeze_support()
    main()
