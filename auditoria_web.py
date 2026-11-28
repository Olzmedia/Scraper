"""
============================================================
 AUDITORÍA WEB  →  oportunidad de venta de servicios web/digitales
============================================================
Para cada negocio revisa su sitio (sin navegador, solo HTTP) y detecta
qué le falta. Con eso calcula:

  · oportunidad        0-10  (más alto = más necesita tus servicios)
  · servicio_sugerido        qué ofrecerle primero
  · problemas_web            lista legible, sirve para el mensaje
  · web_cms / web_https / web_movil / web_seg / web_anio

Señales:
  sin web .......................... página web nueva
  web caída / no responde .......... rediseño / reactivar
  sin HTTPS (candado) .............. rediseño + seguridad
  no adaptada a móvil .............. rediseño
  lenta (> 3 s) .................... optimización / hosting
  © de hace 3+ años ................ desactualizada
  hecha con constructor gratuito ... rediseño profesional
  comercio sin tienda online ....... tienda virtual
  sin WhatsApp ni chat en la web ... chatbot IA / WhatsApp
  sin analítica / sin SEO básico ... marketing y SEO
"""
import re
import time
import datetime
import urllib.parse

ANIO = datetime.date.today().year

CONSTRUCTORES = {
    "Wix": ("wixstatic.com", "wix.com"),
    "Webnode": ("webnode.",),
    "Jimdo": ("jimdo",),
    "GoDaddy Builder": ("img1.wsimg.com", "godaddysites.com"),
    "Blogger": ("blogger.com", "blogspot."),
    "Google Sites": ("sites.google.com",),
    "Site123": ("site123",),
    "Weebly": ("weebly",),
}
CMS = {
    "WordPress": ("wp-content", "wp-includes"),
    "Shopify": ("cdn.shopify.com",),
    "Squarespace": ("squarespace",),
    "Joomla": ("/media/jui/", "joomla"),
    "Drupal": ("drupal",),
    "PrestaShop": ("prestashop",),
    "Magento": ("mage/", "magento"),
}
RE_TIENDA = re.compile(r"woocommerce|cdn\.shopify|add[-_]to[-_]cart|/carrito|/cart\b|"
                       r"agregar al carrito|añadir al carrito|prestashop|mercadoshops|"
                       r"tiendanube|vtex", re.I)
RE_CHAT = re.compile(r"wa\.me/|api\.whatsapp\.com|whatsapp\.com/send|tawk\.to|crisp\.chat|"
                     r"intercom|livechat|manychat|tidio|zendesk|jivosite|botpress|"
                     r"chatbot|joinchat|click to chat", re.I)
RE_APERTURA = re.compile(r"nueva apertura|reci[eé]n inaugurad|gran apertura|grand opening|"
                         r"abrimos nuestras puertas|pr[oó]xima apertura|ya abrimos|"
                         r"inauguramos|nueva sede|nueva sucursal", re.I)
RE_EMPLEO_WEB = re.compile(r"trabaja con nosotros|[uú]nete a nuestro equipo|vacantes|"
                           r"estamos contratando|we.?re hiring|buscamos (?:un|una)", re.I)
RE_ROL_WEB = re.compile(r"marketing|mercadeo|community manager|redes sociales|social media|"
                        r"dise[nñ]ador|contenido digital", re.I)
RE_ANALITICA = re.compile(r"googletagmanager|gtag\(|google-analytics|fbq\(|"
                          r"connect\.facebook\.net|hotjar|clarity\.ms", re.I)
RE_ANIO = re.compile(r"(?:©|&copy;|copyright|derechos reservados)[^<]{0,40}?((?:19|20)\d{2})"
                     r"(?:\s*[-–]\s*((?:19|20)\d{2}))?", re.I)
# rubros que normalmente venden productos (si no tienen tienda → oportunidad)
RE_COMERCIO = re.compile(r"tienda|almac[eé]n|boutique|ropa|calzado|zapater|ferreter|"
                         r"pet ?shop|mascotas|librer|papeler|joyer|[oó]ptica|droguer|farmacia|"
                         r"distribuidor|supermercado|minimercado|licorer|cosm[eé]tic|"
                         r"perfumer|jugueter|muebler|electr[oó]nic|celulares|repuestos|"
                         r"floristeri|panader|pasteler|vivero|agropecuari|deporte", re.I)


def _servicio(prob, sin_web, comercio, tiene_tienda):
    if sin_web:
        return "Página web nueva"
    claves = " ".join(prob)
    if any(k in claves for k in ("caída", "sin HTTPS", "móvil", "desactualizada",
                                 "constructor gratuito")):
        return "Rediseño web"
    if comercio and not tiene_tienda:
        return "Tienda virtual"
    if "lenta" in claves:
        return "Optimización y hosting"
    if "sin WhatsApp" in claves:
        return "Chatbot IA / WhatsApp"
    if "SEO" in claves or "analítica" in claves:
        return "SEO y analítica"
    return "Automatización con IA"


async def auditar(cliente, url, categoria="", timeout=12):
    """Devuelve dict con oportunidad, servicio_sugerido, problemas_web y web_*."""
    res = {"oportunidad": 0.0, "servicio_sugerido": "", "problemas_web": "",
           "web_cms": "", "web_https": "", "web_movil": "", "web_seg": "", "web_anio": "",
           "_senales_web": []}
    comercio = bool(RE_COMERCIO.search(categoria or ""))
    if not url:
        res.update(oportunidad=9.0, servicio_sugerido="Página web nueva",
                   problemas_web="sin página web")
        return res

    if not url.startswith("http"):
        url = "http://" + url
    prob, puntos = [], 0.0
    t0 = time.monotonic()
    try:
        r = await cliente.get(url, timeout=timeout, follow_redirects=True)
        seg = time.monotonic() - t0
        html = r.text[:600_000] if r.status_code < 500 else ""
        final = str(r.url)
    except Exception:
        r, seg, html, final = None, None, "", url

    if r is None or r.status_code >= 400 or len(html) < 300:
        res.update(oportunidad=8.0, servicio_sugerido="Rediseño web",
                   problemas_web="la web no carga o está caída", web_https="",
                   web_seg=f"{seg:.1f}" if seg else "")
        return res

    res["web_seg"] = f"{seg:.1f}"
    bajo = html.lower()
    if RE_APERTURA.search(html):
        res["_senales_web"].append("anuncia apertura o nueva sede en su web")
    m = RE_EMPLEO_WEB.search(html)
    if m and RE_ROL_WEB.search(html[max(0, m.start() - 600):m.end() + 1500]):
        res["_senales_web"].append("busca personal de marketing (en su web)")

    https = final.startswith("https://")
    res["web_https"] = "sí" if https else "no"
    if not https:
        prob.append("sin HTTPS (el navegador la marca como no segura)")
        puntos += 2

    movil = bool(re.search(r'<meta[^>]+name=["\']viewport', html, re.I))
    res["web_movil"] = "sí" if movil else "no"
    if not movil:
        prob.append("no está adaptada a móvil")
        puntos += 2

    if seg > 3:
        prob.append(f"lenta ({seg:.1f} s en responder)")
        puntos += 1.5

    gen = re.search(r'<meta[^>]+name=["\']generator["\'][^>]+content=["\']([^"\']+)', html, re.I)
    for nombre, marcas in CONSTRUCTORES.items():
        if any(m in bajo for m in marcas) or any(m in urllib.parse.urlparse(final).netloc
                                                  for m in marcas):
            res["web_cms"] = nombre
            prob.append(f"hecha con constructor gratuito ({nombre})")
            puntos += 1
            break
    if not res["web_cms"]:
        for nombre, marcas in CMS.items():
            if any(m in bajo for m in marcas):
                res["web_cms"] = nombre
                break
    if gen and not res["web_cms"]:
        res["web_cms"] = gen.group(1)[:40]
    if gen and "wordpress" in gen.group(1).lower():
        m = re.search(r"(\d+)\.(\d+)", gen.group(1))
        if m and int(m.group(1)) < 6:
            prob.append(f"WordPress desactualizado ({gen.group(1)})")
            puntos += 1

    anios = [int(y) for a in RE_ANIO.findall(html) for y in a if y]
    anios = [y for y in anios if 1995 <= y <= ANIO]
    if anios:
        ult = max(anios)
        res["web_anio"] = str(ult)
        if ult <= ANIO - 3:
            prob.append(f"desactualizada (© {ult})")
            puntos += 1.5

    tiene_tienda = bool(RE_TIENDA.search(html))
    if comercio and not tiene_tienda:
        prob.append("vende productos pero no tiene tienda online")
        puntos += 1.5

    if not RE_CHAT.search(html):
        prob.append("sin WhatsApp ni chat en la web")
        puntos += 1

    if not RE_ANALITICA.search(html):
        prob.append("sin analítica (no mide sus visitas)")
        puntos += 0.5
    titulo = re.search(r"<title[^>]*>\s*([^<]{3,})", html, re.I)
    desc = re.search(r'<meta[^>]+name=["\']description["\'][^>]+content=["\'][^"\']{20,}',
                     html, re.I)
    if not titulo or not desc:
        prob.append("SEO básico incompleto (título o descripción)")
        puntos += 0.5

    res["oportunidad"] = round(min(10.0, puntos), 1)
    res["problemas_web"] = "; ".join(prob)
    res["servicio_sugerido"] = _servicio(prob, False, comercio, tiene_tienda)
    return res


# ------------------------------------------------------------
#  puntaje pet-friendly (objetivo "aliados")
# ------------------------------------------------------------
def puntaje_mascotas(texto):
    """0-10 según la política de mascotas y el entorno del alojamiento."""
    t = (texto or "").lower()
    if not t:
        return 0.0
    if re.search(r"no se admiten mascotas|pets are not allowed|no pets", t):
        return 0.0
    s = 0.0
    if re.search(r"se admiten mascotas|acepta(?:n)? mascotas|pet.?friendly|pets? (?:are )?allowed|"
                 r"mascotas (?:permitidas|bienvenidas)", t):
        s += 3
    if re.search(r"sin cargo|gratis|gratuit|no se aplica(?:n)? ning[uú]n cargo|free of charge|"
                 r"sin costo", t):
        s += 3
    elif re.search(r"puede aplicarse un cargo|cargo adicional|charges? may apply|tarifa", t):
        s += 1
    if re.search(r"perros grandes|cualquier tama[nñ]o|todas las razas|todos los tama[nñ]os|"
                 r"large dogs", t):
        s += 2
    if re.search(r"jard[ií]n|patio|zona verde|[aá]reas? verdes?|parque|garden", t):
        s += 1
    if re.search(r"playa|beach|frente al mar", t):
        s += 1
    return round(min(10.0, s), 1)


# ------------------------------------------------------------
#  paso común a todas las fuentes (antes de guardar el lead)
# ------------------------------------------------------------
def normalizar_objetivo(o):
    """'servicios' | 'aliados' | 'general' (acepta los nombres de la v5.5.0)."""
    return {"olz": "servicios", "colabella": "aliados"}.get(o or "", o or "general")


async def postproceso(datos, cliente, cfg, texto_mascotas=""):
    """Web activa, auditoría web, puntaje pet-friendly y score final."""
    import scraper_google_maps as motor
    import verificacion
    objetivo = normalizar_objetivo(cfg["busqueda"].get("objetivo"))
    auditar = cfg["extraccion"].get("auditar_web", objetivo == "servicios")

    if auditar and cliente:
        a = await auditar_web(cliente, datos)
        datos.update(a)
        if datos.get("sitio_web"):
            datos["web_activa"] = "no" if "no carga" in a["problemas_web"] else "sí"
    elif datos.get("sitio_web") and cliente:
        activa = await verificacion.web_responde(cliente, datos["sitio_web"])
        datos["web_activa"] = "sí" if activa else ("no" if activa is False else "")

    if texto_mascotas or datos.get("mascotas"):
        datos["puntaje_mascotas"] = puntaje_mascotas(
            f"{datos.get('mascotas', '')} {texto_mascotas}")

    # ---- señales de buen momento ----
    senales = []
    if datos.get("_senal_maps"):
        senales.append(datos["_senal_maps"])
    try:
        n_res = int(re.sub(r"[^\d]", "", str(datos.get("resenas") or "")) or -1)
    except ValueError:
        n_res = -1
    if "google.com/maps" in (datos.get("url_maps") or ""):
        if 0 <= n_res < 15:
            senales.append(f"pocas reseñas ({n_res}): negocio nuevo o con poca presencia")
        elif n_res < 0 and not datos.get("calificacion"):
            senales.append("sin reseñas en Maps: negocio nuevo o con poca presencia")
    senales += datos.pop("_senales_web", []) or []
    if cfg["extraccion"].get("buscar_vacantes") and cliente and datos.get("nombre"):
        import busqueda_web
        v = await busqueda_web.vacantes_marketing(cliente, datos["nombre"],
                                                  datos.get("zona") or "")
        if v:
            senales.append(f"vacante de marketing: {v}")
    datos["senales"] = "; ".join(dict.fromkeys(senales))

    base = motor.calcular_score(datos)
    if datos.get("decisor") or datos.get("email_decisor"):
        base += 1
    try:
        if objetivo == "servicios":
            base += 0.6 * float(datos.get("oportunidad") or 0)
            base += min(2.0, 1.0 * len(senales))
        elif objetivo == "aliados":
            base += 0.5 * float(datos.get("puntaje_mascotas") or 0)
    except ValueError:
        pass
    datos["score"] = round(base, 1)
    datos["detalle"] = detalle_mensaje(datos, objetivo)
    return datos


async def auditar_web(cliente, datos):
    return await auditar(cliente, datos.get("sitio_web", ""), datos.get("categoria", ""))


def detalle_mensaje(datos, objetivo):
    """Una frase concreta del negocio para personalizar el mensaje ({detalle})."""
    if objetivo == "aliados" or datos.get("mascotas"):
        m = re.sub(r"^\s*(?:mascotas|pets?)\s*:\s*", "", datos.get("mascotas") or "", flags=re.I)
        m = re.split(r"[.;\n]", m)[0].strip()
        zona = (datos.get("zona") or "").split(",")[0]
        if m and re.search(r"admit|acept|permit|allowed|bienvenid", m, re.I) and \
                not re.search(r"\bno\b", m, re.I):
            return f"vimos que en su alojamiento {m[0].lower() + m[1:]}" + \
                   (f" en {zona}" if zona else "")
        return f"vimos que reciben huéspedes con mascotas{f' en {zona}' if zona else ''}"
    p = (datos.get("problemas_web") or "").split(";")[0].strip()
    if p == "sin página web":
        return "notamos que todavía no tienen página web"
    if p:
        return f"revisamos su página y notamos que está {p}" if p.startswith(
            ("lenta", "desactualizada", "hecha")) else f"revisamos su página y notamos: {p}"
    return ""
