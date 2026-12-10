"""
============================================================
 CORREO DE ENVÍO  ·  SMTP (enviar) + IMAP (leer respuestas)
============================================================
Gmail, Outlook / Microsoft 365 o el correo de tu dominio (cPanel, Zoho,
Hostinger…). Se usa una CONTRASEÑA DE APLICACIÓN, no la contraseña normal:
  · Gmail: myaccount.google.com → Seguridad → Verificación en 2 pasos →
    Contraseñas de aplicaciones.
  · Outlook/Microsoft 365: depende de la cuenta; si no permite contraseñas
    de aplicación, usa el correo de tu dominio.

La contraseña se guarda CIFRADA con tu usuario de Windows (DPAPI): solo tu
usuario, en este computador, puede leerla.

Buenas prácticas incluidas:
  · texto plano (mejor entrega que HTML), Message-ID propio, respuestas en
    el mismo hilo (In-Reply-To / References),
  · cabecera List-Unsubscribe (botón "darse de baja" de Gmail/Outlook),
  · adjunto del informe PDF en el primer correo (opcional).
"""
import os
import re
import ssl
import json
import base64
import imaplib
import smtplib
import email
import email.utils
import email.header
from email.message import EmailMessage

PRESETS = {
    "gmail": {"smtp_host": "smtp.gmail.com", "smtp_port": 465, "smtp_ssl": True,
              "imap_host": "imap.gmail.com", "imap_port": 993},
    "outlook": {"smtp_host": "smtp.office365.com", "smtp_port": 587, "smtp_ssl": False,
                "imap_host": "outlook.office365.com", "imap_port": 993},
    "zoho": {"smtp_host": "smtp.zoho.com", "smtp_port": 465, "smtp_ssl": True,
             "imap_host": "imap.zoho.com", "imap_port": 993},
    "otro": {"smtp_host": "", "smtp_port": 465, "smtp_ssl": True,
             "imap_host": "", "imap_port": 993},
}

DEFECTO = {
    "proveedor": "gmail", "email": "", "nombre": "", "usuario": "",
    "smtp_host": "smtp.gmail.com", "smtp_port": 465, "smtp_ssl": True,
    "imap_host": "imap.gmail.com", "imap_port": 993,
    "limite_diario": 30, "hora_desde": 9, "hora_hasta": 17, "solo_habiles": True,
    "pausa_min": 90, "pausa_max": 240, "adjuntar_informe": True,
    "envio_activo": False,
}


# ------------------------------------------------------------
#  cifrado de la contraseña (Windows DPAPI; respaldo en otros SO)
# ------------------------------------------------------------
def _dpapi(datos, cifrar):
    import ctypes
    from ctypes import wintypes

    class BLOB(ctypes.Structure):
        _fields_ = [("cbData", wintypes.DWORD), ("pbData", ctypes.POINTER(ctypes.c_char))]
    buf = ctypes.create_string_buffer(datos, len(datos))
    entrada = BLOB(len(datos), ctypes.cast(buf, ctypes.POINTER(ctypes.c_char)))
    salida = BLOB()
    f = (ctypes.windll.crypt32.CryptProtectData if cifrar
         else ctypes.windll.crypt32.CryptUnprotectData)
    if not f(ctypes.byref(entrada), None, None, None, None, 0x01, ctypes.byref(salida)):
        raise OSError("DPAPI falló")
    try:
        return ctypes.string_at(salida.pbData, salida.cbData)
    finally:
        ctypes.windll.kernel32.LocalFree(salida.pbData)


def cifrar(texto):
    if not texto:
        return ""
    b = texto.encode("utf-8")
    if os.name == "nt":
        return "dpapi:" + base64.b64encode(_dpapi(b, True)).decode()
    return "b64:" + base64.b64encode(b).decode()


def descifrar(guardado):
    if not guardado:
        return ""
    tipo, _, dato = guardado.partition(":")
    raw = base64.b64decode(dato)
    if tipo == "dpapi":
        return _dpapi(raw, False).decode("utf-8")
    return raw.decode("utf-8")


# ------------------------------------------------------------
#  configuración (por perfil)
# ------------------------------------------------------------
def ruta_config(dir_perfil):
    return os.path.join(dir_perfil, "correo.json")


def cargar(dir_perfil):
    c = dict(DEFECTO)
    try:
        with open(ruta_config(dir_perfil), encoding="utf-8") as f:
            c.update(json.load(f))
    except Exception:
        pass
    return c


def guardar(dir_perfil, nuevo):
    c = cargar(dir_perfil)
    for k, v in nuevo.items():
        if k == "clave":
            if v:
                c["clave_cifrada"] = cifrar(v)
        elif k in DEFECTO or k in ("clave_cifrada",):
            c[k] = v
    if nuevo.get("proveedor") in PRESETS and nuevo.get("aplicar_preset"):
        c.update(PRESETS[nuevo["proveedor"]])
    os.makedirs(dir_perfil, exist_ok=True)
    with open(ruta_config(dir_perfil), "w", encoding="utf-8") as f:
        json.dump(c, f, ensure_ascii=False, indent=1)
    return c


def publico(c):
    """La configuración sin la contraseña, para la interfaz."""
    d = {k: v for k, v in c.items() if k != "clave_cifrada"}
    d["tiene_clave"] = bool(c.get("clave_cifrada"))
    return d


def lista(c):
    return bool(c.get("email") and c.get("smtp_host") and c.get("clave_cifrada"))


# ------------------------------------------------------------
#  SMTP
# ------------------------------------------------------------
def _conectar_smtp(c, timeout=30):
    ctx = ssl.create_default_context()
    usuario = c.get("usuario") or c["email"]
    try:
        clave = descifrar(c.get("clave_cifrada", ""))
    except Exception:
        raise RuntimeError("No se pudo leer la contraseña guardada (¿otro usuario o computador?). "
                           "Vuelve a escribirla en Ajustes → Correo de envío.") from None
    if c.get("smtp_ssl", True):
        s = smtplib.SMTP_SSL(c["smtp_host"], int(c["smtp_port"]), timeout=timeout, context=ctx)
    else:
        s = smtplib.SMTP(c["smtp_host"], int(c["smtp_port"]), timeout=timeout)
        s.ehlo()
        if s.has_extn("starttls"):
            s.starttls(context=ctx)
            s.ehlo()
    if clave and s.has_extn("auth"):
        s.login(usuario, clave)
    return s


RE_EMAIL_OK = re.compile(r"^[A-Za-z0-9._%+\-']+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$")


def email_valido(e):
    return bool(e) and len(e) <= 254 and bool(RE_EMAIL_OK.match(e.strip()))


def _linea(t, maximo=200):
    """Una sola línea: evita que un asunto con saltos de línea rompa las cabeceras."""
    return re.sub(r"[\r\n\t]+", " ", str(t or "")).strip()[:maximo]


def construir(c, para, asunto, cuerpo, adjunto=None, en_respuesta_a="", referencias=""):
    """EmailMessage listo para enviar + su Message-ID."""
    if not email_valido(para):
        raise ValueError(f"Dirección de correo no válida: {para!r}")
    asunto = _linea(asunto) or "(sin asunto)"
    m = EmailMessage()
    dominio = c["email"].split("@")[-1] or "localhost"
    mid = email.utils.make_msgid(domain=dominio)
    m["Message-ID"] = mid
    m["From"] = email.utils.formataddr((_linea(c.get("nombre"), 80), c["email"]))
    m["To"] = para.strip()
    m["Subject"] = asunto
    m["Date"] = email.utils.formatdate(localtime=True)
    m["List-Unsubscribe"] = f"<mailto:{c['email']}?subject=baja>"
    if en_respuesta_a:
        m["In-Reply-To"] = en_respuesta_a
        m["References"] = (referencias + " " + en_respuesta_a).strip()
    m.set_content(cuerpo)
    if adjunto and os.path.isfile(adjunto):
        with open(adjunto, "rb") as f:
            m.add_attachment(f.read(), maintype="application", subtype="pdf",
                             filename=os.path.basename(adjunto))
    return m, mid


def enviar(c, mensajes):
    """Envía una lista de EmailMessage en una sola conexión. Devuelve errores por índice."""
    errores = {}
    s = _conectar_smtp(c)
    try:
        for i, m in enumerate(mensajes):
            try:
                s.send_message(m)
            except smtplib.SMTPRecipientsRefused as e:
                errores[i] = f"destinatario rechazado: {list(e.recipients.values())[:1]}"
            except Exception as e:
                errores[i] = str(e)[:200]
    finally:
        try:
            s.quit()
        except Exception:
            pass
    return errores


# ------------------------------------------------------------
#  IMAP (respuestas)
# ------------------------------------------------------------
def _decodificar(valor):
    try:
        return str(email.header.make_header(email.header.decode_header(valor or "")))
    except Exception:
        return valor or ""


def _texto_de(msg):
    if msg.is_multipart():
        for parte in msg.walk():
            if parte.get_content_type() == "text/plain" and \
                    "attachment" not in str(parte.get("Content-Disposition", "")):
                try:
                    return parte.get_payload(decode=True).decode(
                        parte.get_content_charset() or "utf-8", "replace")
                except Exception:
                    continue
        for parte in msg.walk():
            if parte.get_content_type() == "text/html":
                h = parte.get_payload(decode=True).decode(
                    parte.get_content_charset() or "utf-8", "replace")
                return re.sub(r"<[^>]+>", " ", h)
        return ""
    try:
        return msg.get_payload(decode=True).decode(msg.get_content_charset() or "utf-8",
                                                    "replace")
    except Exception:
        return str(msg.get_payload())


def leer_recientes(c, desde_fecha, maximo=300, imap_cls=None):
    """Mensajes de INBOX desde una fecha (datetime.date):
    [{de, asunto, fecha, in_reply_to, references, texto, auto, cabeceras}]"""
    imap_cls = imap_cls or imaplib.IMAP4_SSL
    usuario = c.get("usuario") or c["email"]
    m = imap_cls(c["imap_host"], int(c.get("imap_port", 993)))
    try:
        m.login(usuario, descifrar(c.get("clave_cifrada", "")))
        m.select("INBOX", readonly=True)
        typ, data = m.search(None, "SINCE", desde_fecha.strftime("%d-%b-%Y"))
        ids = (data[0] or b"").split()[-maximo:]
        salida = []
        for i in ids:
            typ, d = m.fetch(i, "(BODY.PEEK[])")
            if not d or not isinstance(d[0], tuple):
                continue
            msg = email.message_from_bytes(d[0][1])
            de = email.utils.parseaddr(msg.get("From", ""))[1].lower()
            auto = bool(msg.get("Auto-Submitted", "no").lower() != "no" or
                        msg.get("X-Autoreply") or msg.get("X-Autorespond") or
                        msg.get("Precedence", "").lower() in ("auto_reply", "bulk", "junk"))
            salida.append({
                "de": de, "asunto": _decodificar(msg.get("Subject")),
                "fecha": msg.get("Date", ""), "message_id": msg.get("Message-ID", ""),
                "in_reply_to": msg.get("In-Reply-To", ""),
                "references": msg.get("References", ""),
                "texto": _texto_de(msg)[:6000], "auto": auto,
            })
        return salida
    finally:
        try:
            m.logout()
        except Exception:
            pass


def probar(c, imap_cls=None):
    """(ok_smtp, ok_imap, mensaje)"""
    try:
        s = _conectar_smtp(c, timeout=20)
        s.quit()
        ok_s = True
        msg = "Envío (SMTP) correcto."
    except smtplib.SMTPAuthenticationError:
        return False, False, ("El servidor rechazó el usuario o la contraseña. Usa una "
                              "contraseña de aplicación (no la normal).")
    except Exception as e:
        return False, False, f"No se pudo conectar para enviar: {e}"
    try:
        imap_cls = imap_cls or imaplib.IMAP4_SSL
        m = imap_cls(c["imap_host"], int(c.get("imap_port", 993)))
        m.login(c.get("usuario") or c["email"], descifrar(c.get("clave_cifrada", "")))
        m.logout()
        return ok_s, True, msg + " Lectura de respuestas (IMAP) correcta."
    except Exception as e:
        return ok_s, False, msg + f" Pero no se pudo leer la bandeja (IMAP): {e}"
