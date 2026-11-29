"""
============================================================
 INFORME PDF  ·  "Diagnóstico digital" para enviar al prospecto
============================================================
Una página (dos si hay capturas) con la marca de quien usa el programa:
  · portada: logo, nombre del negocio, nota 0-100 y resumen
  · lista de revisión: web, HTTPS, móvil, velocidad, actualización,
    plataforma, tienda, WhatsApp/chat, analítica, SEO, Google Maps,
    canales de contacto (✔ bien · ! a mejorar · – no aplica)
  · capturas de su web en computador y celular
  · qué encontramos y qué recomendamos (en lenguaje de negocio)
  · servicio recomendado y datos de contacto de quien envía

Todo sale de información pública: su sitio web y Google Maps. No se
inventan cifras ni estadísticas.
"""
import io
import re
import base64
import datetime

from reportlab.lib.pagesizes import A4
from reportlab.lib.units import mm
from reportlab.lib.colors import HexColor, white
from reportlab.lib.utils import ImageReader, simpleSplit
from reportlab.pdfgen import canvas

GRIS = HexColor("#1F2329")
GRIS2 = HexColor("#5A606B")
GRIS3 = HexColor("#E6E8EB")
FONDO = HexColor("#F6F7F9")
VERDE = HexColor("#22A06B")
AMBAR = HexColor("#E8A100")
ROJO = HexColor("#D64545")

# qué significa cada problema y qué se recomienda (sin cifras inventadas)
EXPLICACIONES = [
    (r"sin página web", "No tienen página web",
     "Quien los busca en Google solo encuentra su ficha de Maps o sus redes: no puede ver "
     "sus servicios con calma, comparar ni pedir una cotización fuera de horario.",
     "Una página propia, rápida y pensada para celular, con botón de WhatsApp y formulario."),
    (r"no carga|caída", "La página no carga",
     "Quien entra cree que el negocio cerró o no es confiable, y se va con la competencia.",
     "Reactivar el sitio con un hosting estable y monitoreo para que no vuelva a caerse."),
    (r"sin HTTPS", "La conexión no es segura (sin candado)",
     "Los navegadores la marcan como «No segura». Eso genera desconfianza y Google prioriza "
     "los sitios con HTTPS.",
     "Instalar certificado SSL y redirigir todo el tráfico a HTTPS."),
    (r"móvil", "No está adaptada a celular",
     "La mayoría de las visitas llegan desde el celular. Si hay que hacer zoom para leer, "
     "el visitante abandona.",
     "Diseño adaptable (responsive) que se vea bien en cualquier pantalla."),
    (r"lenta", "La página es lenta",
     "Cada segundo de espera hace que más visitantes se vayan antes de ver la oferta, "
     "y Google tiene en cuenta la velocidad para posicionar.",
     "Optimizar imágenes y código, y un hosting más rápido."),
    (r"desactualizada", "La página parece desactualizada",
     "Un año antiguo en el pie de página transmite que el negocio podría no estar activo.",
     "Actualizar contenidos, fotos y datos, con un plan de mantenimiento."),
    (r"WordPress desactualizado", "WordPress desactualizado",
     "Las versiones antiguas tienen fallos de seguridad conocidos que se aprovechan para "
     "infectar sitios.",
     "Actualizar WordPress, plugins y tema, con copias de seguridad automáticas."),
    (r"constructor gratuito", "Hecha con un constructor gratuito",
     "Estas plataformas limitan el diseño, la velocidad y el posicionamiento, y el sitio no "
     "es realmente suyo.",
     "Un sitio profesional con dominio y código a nombre del negocio."),
    (r"tienda online", "Vende productos pero no tiene tienda online",
     "Cada venta depende de una conversación manual; no reciben pedidos mientras duermen.",
     "Tienda virtual con catálogo, pagos en línea y envíos."),
    (r"sin WhatsApp", "No hay WhatsApp ni chat en la página",
     "El visitante con una duda no tiene cómo preguntar al instante y muchas consultas se "
     "pierden.",
     "Botón de WhatsApp y un asistente (chatbot) que responda preguntas frecuentes 24/7."),
    (r"analítica", "No miden sus visitas",
     "Sin analítica no saben cuántas personas visitan la página, de dónde llegan ni qué "
     "buscan.",
     "Configurar Google Analytics y medir contactos y ventas."),
    (r"SEO", "SEO básico incompleto",
     "Sin título y descripción optimizados, Google muestra un texto genérico y aparecen "
     "menos en las búsquedas.",
     "Optimizar títulos, descripciones y la ficha de Google del negocio."),
]


def _hex(c, defecto="#F6C200"):
    try:
        return HexColor(c if (c or "").startswith("#") else defecto)
    except Exception:
        return HexColor(defecto)


def _logo(data_url):
    if not data_url:
        return None
    try:
        b = base64.b64decode(data_url.split(",", 1)[1] if "," in data_url else data_url)
        return ImageReader(io.BytesIO(b))
    except Exception:
        return None


def nota(lead):
    """0-100: cuánto está aprovechando su presencia digital (100 = excelente)."""
    try:
        o = float(lead.get("oportunidad") or 0)
    except ValueError:
        o = 0
    if not lead.get("sitio_web"):
        return 15
    return max(5, min(100, int(round(100 - o * 9))))


def filas_revision(lead):
    """[(etiqueta, estado 'ok'|'mal'|'na', detalle)]"""
    p = (lead.get("problemas_web") or "").lower()
    web = lead.get("sitio_web", "")
    sin_web = not web
    caida = "no carga" in p
    f = []
    f.append(("Página web", "mal" if sin_web or caida else "ok",
              "no tiene" if sin_web else ("no carga" if caida else
                                          re.sub(r"^https?://(www\.)?", "", web).rstrip("/"))))
    if not sin_web and not caida:
        f.append(("Conexión segura (HTTPS)", "mal" if "sin https" in p else "ok",
                  "sin candado" if "sin https" in p else "con candado"))
        f.append(("Adaptada a celular", "mal" if "móvil" in p else "ok",
                  "no se adapta" if "móvil" in p else "sí"))
        seg = lead.get("web_seg") or ""
        f.append(("Velocidad de respuesta", "mal" if "lenta" in p else "ok",
                  f"{seg} s" if seg else "—"))
        anio = lead.get("web_anio") or ""
        f.append(("Actualizada", "mal" if "desactualizada" in p else ("ok" if anio else "na"),
                  f"© {anio}" if anio else "no indica año"))
        cms = lead.get("web_cms") or ""
        f.append(("Plataforma", "mal" if "constructor" in p or "wordpress desactualizado" in p
                  else ("ok" if cms else "na"), cms or "no identificada"))
        if "tienda online" in p:
            f.append(("Tienda online", "mal", "vende productos sin tienda"))
        f.append(("WhatsApp o chat en la web", "mal" if "sin whatsapp" in p else "ok",
                  "no tiene" if "sin whatsapp" in p else "sí"))
        f.append(("Mide sus visitas (analítica)", "mal" if "analítica" in p else "ok",
                  "no" if "analítica" in p else "sí"))
        f.append(("SEO básico", "mal" if "seo" in p else "ok",
                  "incompleto" if "seo" in p else "título y descripción"))
    cal, res = lead.get("calificacion") or "", lead.get("resenas") or ""
    if cal or res or "google.com/maps" in (lead.get("url_maps") or ""):
        try:
            pocas = int(re.sub(r"[^\d]", "", str(res)) or 0) < 15
        except ValueError:
            pocas = True
        f.append(("Google Maps", "mal" if pocas or not cal else "ok",
                  f"{cal}/5 · {res or 0} reseñas" if cal else "sin reseñas"))
    canales = [n for n, k in (("teléfono", "telefono"), ("WhatsApp", "whatsapp"),
                              ("correo", "email"), ("Instagram", "instagram"),
                              ("Facebook", "facebook")) if lead.get(k)]
    f.append(("Canales de contacto", "ok" if len(canales) >= 2 else "mal",
              ", ".join(canales) or "ninguno visible"))
    return f


def hallazgos(lead):
    p = lead.get("problemas_web") or ("sin página web" if not lead.get("sitio_web") else "")
    out = []
    for rx, titulo, por_que, que_hacer in EXPLICACIONES:
        if re.search(rx, p, re.I) and titulo not in [o[0] for o in out]:
            out.append((titulo, por_que, que_hacer))
    return out


def _parrafo(c, texto, x, y, ancho, fuente="Helvetica", tam=9.5, color=GRIS, inter=1.35):
    c.setFont(fuente, tam)
    c.setFillColor(color)
    for linea in simpleSplit(texto, fuente, tam, ancho):
        c.drawString(x, y, linea)
        y -= tam * inter
    return y


def _icono(c, x, y, estado):
    col = {"ok": VERDE, "mal": ROJO, "na": GRIS2}[estado]
    c.setFillColor(col)
    c.circle(x, y + 3, 5.2, stroke=0, fill=1)
    c.setFillColor(white)
    c.setStrokeColor(white)
    c.setLineWidth(1.4)
    if estado == "ok":
        c.line(x - 2.4, y + 3, x - 0.6, y + 1.2)
        c.line(x - 0.6, y + 1.2, x + 2.6, y + 5)
    elif estado == "mal":
        c.setFont("Helvetica-Bold", 8)
        c.drawCentredString(x, y + 0.2, "!")
    else:
        c.line(x - 2.4, y + 3, x + 2.4, y + 3)


def generar(lead, mis, ruta_pdf, escritorio=None, celular=None):
    """Crea el PDF. mis = datos de quien envía (mi_nombre, mi_empresa, mi_web,
    mi_telefono, mi_email, mi_color, mi_logo)."""
    acento = _hex(mis.get("mi_color"))
    logo = _logo(mis.get("mi_logo"))
    W, H = A4
    M = 18 * mm
    c = canvas.Canvas(ruta_pdf, pagesize=A4)
    c.setTitle(f"Diagnóstico digital — {lead.get('nombre', '')}")
    c.setAuthor(mis.get("mi_empresa") or mis.get("mi_nombre") or "")

    def cabecera():
        c.setFillColor(acento)
        c.rect(0, H - 4, W, 4, stroke=0, fill=1)
        y = H - 16 * mm
        if logo:
            iw, ih = logo.getSize()
            h = 11 * mm
            w = min(45 * mm, iw * h / ih)
            c.drawImage(logo, M, y - h + 4 * mm, w, h, mask="auto", preserveAspectRatio=True)
            xt = M + w + 4 * mm
        else:
            xt = M
        c.setFillColor(GRIS)
        c.setFont("Helvetica-Bold", 11)
        c.drawString(xt, y, mis.get("mi_empresa") or "")
        c.setFont("Helvetica", 8.5)
        c.setFillColor(GRIS2)
        c.drawString(xt, y - 11, re.sub(r"^https?://", "", mis.get("mi_web") or ""))
        c.drawRightString(W - M, y, datetime.date.today().strftime("%d/%m/%Y"))

    def pie(n):
        c.setFont("Helvetica", 7.5)
        c.setFillColor(GRIS2)
        c.drawString(M, 10 * mm, "Diagnóstico elaborado con información pública del sitio web "
                                 "y de Google Maps del negocio.")
        c.drawRightString(W - M, 10 * mm, f"{n}")

    # ---------------- página 1 ----------------
    cabecera()
    y = H - 40 * mm
    c.setFillColor(GRIS2)
    c.setFont("Helvetica", 10)
    c.drawString(M, y, "DIAGNÓSTICO DIGITAL")
    y -= 10 * mm
    c.setFillColor(GRIS)
    c.setFont("Helvetica-Bold", 22)
    for linea in simpleSplit(lead.get("nombre", ""), "Helvetica-Bold", 22, W - 2 * M - 45 * mm)[:2]:
        c.drawString(M, y, linea)
        y -= 9 * mm
    c.setFont("Helvetica", 10)
    c.setFillColor(GRIS2)
    sub = " · ".join(x for x in (lead.get("categoria"), (lead.get("zona") or "").split(",")[0]) if x)
    c.drawString(M, y + 2 * mm, sub)

    # nota
    n = nota(lead)
    col = VERDE if n >= 70 else (AMBAR if n >= 45 else ROJO)
    cx, cy = W - M - 20 * mm, H - 58 * mm
    c.setFillColor(FONDO)
    c.circle(cx, cy, 19 * mm, stroke=0, fill=1)
    c.setStrokeColor(col)
    c.setLineWidth(5)
    c.arc(cx - 17 * mm, cy - 17 * mm, cx + 17 * mm, cy + 17 * mm, 90, -360 * n / 100)
    c.setFillColor(GRIS)
    c.setFont("Helvetica-Bold", 24)
    c.drawCentredString(cx, cy - 3 * mm, str(n))
    c.setFont("Helvetica", 7.5)
    c.setFillColor(GRIS2)
    c.drawCentredString(cx, cy - 8.5 * mm, "de 100")

    # resumen (debajo del círculo de la nota)
    y = min(y - 8 * mm, cy - 24 * mm)
    malos = [f for f in filas_revision(lead) if f[1] == "mal"]
    if not lead.get("sitio_web"):
        resumen = ("Hoy el negocio no tiene página web propia. Encontramos oportunidades "
                   "claras para que más clientes lo encuentren y le escriban.")
    elif malos:
        resumen = (f"Revisamos su presencia digital y encontramos {len(malos)} "
                   f"punto{'s' if len(malos) != 1 else ''} a mejorar. Los más importantes "
                   f"están abajo, con lo que recomendamos hacer.")
    else:
        resumen = "Su presencia digital está en buen estado. Abajo el detalle de la revisión."
    c.setFillColor(FONDO)
    c.roundRect(M, y - 15 * mm, W - 2 * M, 18 * mm, 3 * mm, stroke=0, fill=1)
    c.setFillColor(acento)
    c.rect(M, y - 15 * mm, 1.4 * mm, 18 * mm, stroke=0, fill=1)
    _parrafo(c, resumen, M + 6 * mm, y - 3 * mm, W - 2 * M - 12 * mm, tam=10.5)
    y -= 25 * mm

    # lista de revisión
    c.setFont("Helvetica-Bold", 12)
    c.setFillColor(GRIS)
    c.drawString(M, y, "Lo que revisamos")
    y -= 8 * mm
    for etiqueta, estado, detalle in filas_revision(lead):
        _icono(c, M + 3 * mm, y, estado)
        c.setFont("Helvetica", 10)
        c.setFillColor(GRIS)
        c.drawString(M + 9 * mm, y, etiqueta)
        c.setFillColor(GRIS2)
        c.setFont("Helvetica", 9.5)
        c.drawRightString(W - M, y, (detalle or "")[:60])
        c.setStrokeColor(GRIS3)
        c.setLineWidth(0.6)
        c.line(M, y - 3.2 * mm, W - M, y - 3.2 * mm)
        y -= 8.2 * mm

    # sin web: qué ganaría con una página propia
    if not lead.get("sitio_web"):
        y -= 6 * mm
        c.setFont("Helvetica-Bold", 12)
        c.setFillColor(GRIS)
        c.drawString(M, y, "Lo que ganaría con una página propia")
        y -= 9 * mm
        ventajas = [
            ("Aparecer en Google", "cuando alguien busca su servicio en " +
             ((lead.get("zona") or "su ciudad").split(",")[0]) + ", no solo en Maps o redes."),
            ("Recibir consultas 24/7", "con botón de WhatsApp, formulario y, si quiere, un "
             "asistente que responde las preguntas frecuentes."),
            ("Mostrar servicios y precios", "con fotos, testimonios y ubicación, para que el "
             "cliente llegue decidido."),
            ("Generar confianza", "un dominio propio y un correo profesional dan seriedad frente "
             "a la competencia."),
            ("Medir resultados", "saber cuántas personas lo visitan y cuántas le escriben."),
        ]
        for i, (t, d) in enumerate(ventajas, 1):
            c.setFillColor(acento)
            c.setFont("Helvetica-Bold", 10)
            c.drawString(M, y, f"{i:02d}")
            c.setFillColor(GRIS)
            c.setFont("Helvetica-Bold", 10.5)
            c.drawString(M + 9 * mm, y, t)
            y = _parrafo(c, d, M + 9 * mm, y - 5 * mm, W - 2 * M - 9 * mm, tam=9.5,
                         color=GRIS2) - 4 * mm

    # capturas
    if (escritorio or celular) and y > 85 * mm:
        y -= 4 * mm
        c.setFont("Helvetica-Bold", 12)
        c.setFillColor(GRIS)
        c.drawString(M, y, "Así se ve hoy su página")
        y -= 4 * mm
        alto = min(y - 18 * mm, 68 * mm)
        x = M
        if escritorio:
            img = ImageReader(io.BytesIO(escritorio))
            iw, ih = img.getSize()
            w = min(alto * iw / ih, (W - 2 * M) * 0.72)
            h = w * ih / iw
            c.setStrokeColor(GRIS3)
            c.roundRect(x - 1, y - h - 1, w + 2, h + 2, 2, stroke=1, fill=0)
            c.drawImage(img, x, y - h, w, h)
            x += w + 6 * mm
        if celular:
            img = ImageReader(io.BytesIO(celular))
            iw, ih = img.getSize()
            h = alto
            w = h * iw / ih
            c.setStrokeColor(GRIS3)
            c.roundRect(x - 1, y - h - 1, w + 2, h + 2, 3, stroke=1, fill=0)
            c.drawImage(img, x, y - h, w, h)
    pie(1)
    c.showPage()

    # ---------------- página 2 ----------------
    cabecera()
    y = H - 36 * mm
    c.setFont("Helvetica-Bold", 15)
    c.setFillColor(GRIS)
    c.drawString(M, y, "Qué encontramos y qué recomendamos")
    y -= 10 * mm
    items = hallazgos(lead)
    if not items:
        y = _parrafo(c, "No encontramos problemas importantes. Podemos ayudarle a sacar más "
                        "provecho con automatizaciones y campañas.", M, y, W - 2 * M)
    for i, (titulo, por_que, que_hacer) in enumerate(items[:6], 1):
        if y < 75 * mm:
            break
        c.setFillColor(acento)
        c.setFont("Helvetica-Bold", 10)
        c.drawString(M, y, f"{i:02d}")
        c.setFillColor(GRIS)
        c.setFont("Helvetica-Bold", 11)
        c.drawString(M + 9 * mm, y, titulo)
        y -= 5.5 * mm
        y = _parrafo(c, por_que, M + 9 * mm, y, W - 2 * M - 9 * mm, tam=9.5, color=GRIS2)
        y -= 1 * mm
        y = _parrafo(c, "Recomendación: " + que_hacer, M + 9 * mm, y, W - 2 * M - 9 * mm,
                     fuente="Helvetica-Oblique", tam=9.5, color=GRIS)
        y -= 5 * mm

    # servicio recomendado + contacto
    servicio = lead.get("servicio_sugerido") or ("Página web nueva" if not lead.get("sitio_web")
                                                 else "Mejora de su presencia digital")
    caja = 52 * mm
    yb = max(22 * mm, y - caja)
    c.setFillColor(GRIS)
    c.roundRect(M, yb, W - 2 * M, caja, 4 * mm, stroke=0, fill=1)
    c.setFillColor(acento)
    c.setFont("Helvetica", 9)
    c.drawString(M + 8 * mm, yb + caja - 10 * mm, "NUESTRA RECOMENDACIÓN PARA EMPEZAR")
    c.setFillColor(white)
    c.setFont("Helvetica-Bold", 17)
    c.drawString(M + 8 * mm, yb + caja - 19 * mm, servicio)
    texto = (f"Si le interesa, le mostramos en una llamada corta cómo quedaría y cuánto "
             f"costaría, sin compromiso.")
    _parrafo(c, texto, M + 8 * mm, yb + caja - 27 * mm, W - 2 * M - 16 * mm, tam=9.5,
             color=HexColor("#C9CDD2"))
    datos = [mis.get("mi_nombre"), mis.get("mi_telefono"), mis.get("mi_email"),
             re.sub(r"^https?://", "", mis.get("mi_web") or "")]
    c.setFillColor(white)
    c.setFont("Helvetica-Bold", 10)
    c.drawString(M + 8 * mm, yb + 9 * mm, "  ·  ".join(d for d in datos if d))
    pie(2)
    c.save()
    return ruta_pdf


def nombre_archivo(lead):
    base = re.sub(r"[^\w\- ]", "", lead.get("nombre") or "negocio", flags=re.U).strip()
    return (re.sub(r"\s+", "_", base)[:60] or "negocio") + "_diagnostico.pdf"
