"""
============================================================
 RESPUESTAS  ·  leer la bandeja y detener secuencias
============================================================
Cada 5 minutos (mientras el envío automático está activo) lee los correos
recientes de tu bandeja (IMAP, solo lectura) y:
  · empareja cada respuesta con su lead (por el hilo In-Reply-To /
    References o por la dirección del remitente),
  · REBOTE: si el servidor devolvió el correo, marca el lead y no insiste,
  · RESPUESTA AUTOMÁTICA (fuera de oficina): la registra y sigue,
  · RESPUESTA REAL: detiene la secuencia, pasa el lead a "Respondió" y
    la clasifica:
        interesado · pide_info · ahora_no · no_interesado · baja
    con IA (si hay clave) o por palabras clave. "baja" entra a la lista
    global de bajas y el lead pasa a "Rechazó".
"""
import re
import datetime

CATEGORIAS = {
    "interesado": "🔥 interesado", "pide_info": "💬 pide información",
    "ahora_no": "⏳ ahora no", "no_interesado": "✋ no interesado", "baja": "⛔ pidió la baja",
    "automatica": "🤖 respuesta automática",
}
RE_REBOTE_DE = re.compile(r"mailer-daemon|postmaster|mail-daemon|bounce", re.I)
RE_REBOTE_ASUNTO = re.compile(r"undeliver|delivery status|delivery failure|returned mail|"
                              r"no se pudo entregar|mail delivery failed|"
                              r"non remis|unzustellbar|non recapitat|"
                              r"failure notice|rechazado", re.I)
RE_AUTO = re.compile(r"fuera de (la )?oficina|out of (the )?office|automatic reply|"
                     r"respuesta autom[aá]tica|auto[- ]?reply|abwesenheit|"
                     r"absence|en vacaciones|on vacation|risposta automatica", re.I)
CLAVES = [
    ("baja", r"\b(no me escriba|no me escriban|dar(me)? de baja|baja\b|unsubscribe|"
             r"remove me|stop|no m[aá]s (correos|mensajes)|no contactar|no vuelva)"),
    ("no_interesado", r"no (nos |me )?interesa|no estamos interesad|no gracias|not interested|"
                      r"no, gracias|ya tenemos|ya contamos con|kein interesse|pas int[ée]ress"),
    ("ahora_no", r"m[aá]s adelante|ahora no|no es el momento|el pr[oó]ximo (mes|a[nñ]o)|"
                 r"later|not now|en otro momento"),
    ("interesado", r"me interesa|nos interesa|interesad[oa]s?|agend|reuni[oó]n|llamada|"
                   r"cu[aá]ndo podemos|hablemos|propuesta|cotizaci[oó]n|precio|cu[aá]nto cuesta|"
                   r"interested|let'?s talk|call me|ll[aá]m(e|ame|enos)"),
    ("pide_info", r"m[aá]s informaci[oó]n|informaci[oó]n|detalles|qu[eé] incluye|"
                  r"c[oó]mo funciona|more info|\?"),
]


def limpiar_respuesta(texto):
    """Quita la parte citada ("El lun… escribió:", líneas con >) y firmas largas."""
    lineas = []
    for ln in (texto or "").splitlines():
        if ln.strip().startswith(">"):
            break
        if re.match(r"\s*(El|On|Le|Am|Il)\s.+(escribi[oó]|wrote|a écrit|schrieb|ha scritto)\s*:",
                    ln, re.I):
            break
        if re.match(r"\s*-{2,}\s*(Original|Mensaje original)", ln, re.I):
            break
        if re.match(r"\s*(De|From):\s", ln) and lineas:
            break
        lineas.append(ln)
    return re.sub(r"\n{3,}", "\n\n", "\n".join(lineas)).strip()[:1500]


def clasificar_palabras(texto, asunto=""):
    t = f"{asunto}\n{texto}".lower()
    if (asunto or "").strip().lower() in ("baja", "unsubscribe", "no"):
        return "baja"
    if re.fullmatch(r"\s*(no|no\.|no gracias\.?)\s*", texto or "", re.I):
        return "baja"
    for cat, rx in CLAVES:
        if re.search(rx, t, re.I):
            return cat
    return "pide_info"


async def clasificar_ia(cliente, clave, modelo, texto, asunto=""):
    import ia_mensajes
    cuerpo = {"model": modelo or ia_mensajes.MODELO_DEFECTO, "max_tokens": 20, "temperature": 0,
              "system": ("Clasifica la respuesta de un prospecto a un correo comercial. "
                         "Responde SOLO una palabra: interesado, pide_info, ahora_no, "
                         "no_interesado o baja (si pide no recibir más mensajes)."),
              "messages": [{"role": "user", "content": f"Asunto: {asunto}\n\n{texto[:2500]}"}]}
    r = await cliente.post(ia_mensajes.API_URL, json=cuerpo, timeout=40, headers={
        "x-api-key": clave, "anthropic-version": ia_mensajes.API_VERSION,
        "content-type": "application/json"})
    r.raise_for_status()
    t = "".join(b.get("text", "") for b in r.json().get("content", [])).strip().lower()
    for cat in ("no_interesado", "interesado", "pide_info", "ahora_no", "baja"):
        if cat in t:
            return cat
    raise ValueError(t)


def clasificar(texto, asunto="", ia_conf=None):
    """IA si hay clave; si falla o no hay, palabras clave."""
    if ia_conf and ia_conf.get("clave"):
        try:
            import asyncio
            import httpx

            async def _c():
                async with httpx.AsyncClient() as cl:
                    return await clasificar_ia(cl, ia_conf["clave"], ia_conf.get("modelo"),
                                               texto, asunto)
            return asyncio.run(_c())
        except Exception:
            pass
    return clasificar_palabras(texto, asunto)


def _ids(texto):
    return set(re.findall(r"<[^<>\s]+>", texto or ""))


def procesar(mensajes, envios, bajas_add, ia_conf=None):
    """Aplica los mensajes leídos a envios (dict url→estado). Devuelve
    lista de eventos [(url, tipo, categoria)] — tipo: respuesta|rebote|automatica."""
    por_id, por_correo = {}, {}
    for u, st in envios.items():
        por_correo.setdefault((st.get("email") or "").lower(), u)
        for h in st.get("historial", []):
            if h.get("message_id"):
                por_id[h["message_id"]] = u
    eventos = []
    for m in mensajes:
        mid = m.get("message_id") or ""
        # ya procesado
        if any(mid and mid in [r.get("message_id") for r in st.get("respuestas", [])]
               for st in envios.values()):
            continue
        refs = _ids(m.get("in_reply_to", "")) | _ids(m.get("references", ""))
        texto, asunto, de = m.get("texto", ""), m.get("asunto", ""), m.get("de", "")
        # rebote: el aviso viene del servidor e incluye la dirección original
        if RE_REBOTE_DE.search(de) or RE_REBOTE_ASUNTO.search(asunto):
            u = next((por_id[i] for i in refs if i in por_id), None)
            if not u:
                u = next((uu for c, uu in por_correo.items() if c and c in texto.lower()), None)
            if u and envios[u].get("estado") not in ("rebote",):
                envios[u]["estado"] = "rebote"
                envios[u].setdefault("respuestas", []).append(
                    {"message_id": mid, "fecha": m.get("fecha"), "tipo": "rebote",
                     "texto": limpiar_respuesta(texto)[:400]})
                eventos.append((u, "rebote", ""))
            continue
        u = next((por_id[i] for i in refs if i in por_id), None) or por_correo.get(de)
        if not u:
            continue
        st = envios[u]
        limpio = limpiar_respuesta(texto)
        if m.get("auto") or RE_AUTO.search(asunto) or RE_AUTO.search(limpio[:300]):
            st.setdefault("respuestas", []).append(
                {"message_id": mid, "fecha": m.get("fecha"), "tipo": "automatica",
                 "categoria": "automatica", "texto": limpio[:400]})
            eventos.append((u, "automatica", "automatica"))
            continue
        cat = clasificar(limpio, asunto, ia_conf)
        st.setdefault("respuestas", []).append(
            {"message_id": mid, "fecha": m.get("fecha"), "tipo": "respuesta",
             "categoria": cat, "asunto": asunto, "texto": limpio})
        st["estado"] = "baja" if cat == "baja" else "respondio"
        st["categoria"] = cat
        if cat == "baja":
            bajas_add(st.get("email") or de)
        eventos.append((u, "respuesta", cat))
    return eventos


def revisar(motor, c):
    """Función que usa MotorEnvios.revisar_fn. Devuelve True si hubo cambios."""
    import correo_envio as ce
    import secuencias as sq
    if not c.get("imap_host"):
        return False
    from perfiles import LOCK
    envios = motor.cargar("envios.json", {})
    vivos = {u: s for u, s in envios.items() if s.get("historial")}
    if not vivos:
        return False
    desde = min(sq._dt(s["inicio"]) for s in vivos.values()).date() - datetime.timedelta(days=1)
    mensajes = ce.leer_recientes(c, desde)          # puede tardar: fuera del candado
    ia_conf = motor.ctx.ia_conf()
    with LOCK:
        envios = motor.cargar("envios.json", {})    # versión fresca
        eventos = procesar(mensajes, envios, lambda e: sq.agregar_baja(motor.ctx.dir_datos(), e),
                           ia_conf)
        if eventos:
            motor.guardar("envios.json", envios)
    if not eventos:
        return False
    leads = motor.ctx.leads_por_url()
    for u, tipo, cat in eventos:
        nombre = (leads.get(u) or {}).get("nombre", u)
        if tipo == "rebote":
            motor.ctx.log(f"↩ {nombre}: el correo rebotó; se detiene su secuencia")
        elif tipo == "automatica":
            motor.ctx.log(f"🤖 {nombre}: respuesta automática (fuera de oficina); sigue la secuencia")
        else:
            motor.ctx.seguimiento_set_etapa(u, "rechazo" if cat in ("baja", "no_interesado")
                                            else "respondio")
            motor.ctx.log(f"📥 {nombre} respondió: {CATEGORIAS.get(cat, cat)}")
    return True
