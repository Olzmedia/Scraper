"""
============================================================
 BÚSQUEDA WEB DE RESPALDO  (sitio oficial / Instagram / Facebook)
============================================================
Cuando un alojamiento no aparece en Google Maps, se busca su nombre
en la web (DuckDuckGo, versión HTML, sin navegador) para encontrar:
  · su sitio oficial  → de ahí se sacan email, WhatsApp y teléfono
  · su Instagram / Facebook

Se descartan agencias y portales (Booking, Expedia, TripAdvisor…):
solo se acepta un resultado si el nombre o el dominio coincide con
el del negocio.

Si el buscador empieza a bloquear, se pausa 10 minutos y el resto de
la extracción sigue normal.
"""
import re
import html
import time
import random
import asyncio
import urllib.parse

import scraper_google_maps as motor

log = motor.log

URL_DDG = "https://html.duckduckgo.com/html/"

AGREGADORES = (
    "booking.", "airbnb.", "expedia.", "tripadvisor.", "hotels.com", "agoda.",
    "trivago.", "kayak.", "hostelworld.", "vrbo.", "despegar.", "momondo.",
    "priceline.", "trip.com", "orbitz.", "travelocity.", "hotelscombined.",
    "lonelyplanet.", "minube.", "holidaycheck.", "zenhotels.", "ostrovok.",
    "hotelplanner.", "getyourguide.", "google.", "bing.", "duckduckgo.",
    "wikipedia.", "yelp.", "youtube.", "tiktok.", "pinterest.", "twitter.",
    "x.com", "linkedin.", "wa.me", "whatsapp.", "tripadvisor", "hrs.",
    "reservations.com", "hotel-mix", "trivago", "skyscanner.", "edreams.",
    "rumbo.", "logitravel.", "almundo.", "bestday.", "cheaptickets.",
    "ebookers.", "lastminute.", "otelz.", "hoteles.com", "destinia.",
)

_PAUSA_HASTA = 0.0
_LOCK = asyncio.Lock()


def _palabras(nombre):
    from alojamientos import GENERICAS, _norm
    todas = [w for w in _norm(nombre).split() if len(w) >= 3]
    return [w for w in todas if w not in GENERICAS], todas


def dominio_coincide(nombre, dominio):
    """¿El dominio contiene las palabras importantes del nombre?
    'Hotel Patitas Colonial' ↔ 'hotelpatitascolonial.com' / 'patitas.do'
    'Villa Sol Apartments'   ↔ 'villasolapartments.com'"""
    etiqueta = re.sub(r"[^a-z0-9]", "", dominio.split(".")[0].lower())
    clave, todas = _palabras(nombre)
    if not clave or not etiqueta:
        return False
    if not all(w in etiqueta for w in clave[:2]) and \
            sum(1 for w in clave if w in etiqueta) < max(1, (len(clave) + 1) // 2):
        return False
    # nombres con una sola palabra clave corta ("Sol"): exige otra palabra del nombre
    if len(clave) == 1 and len(clave[0]) < 5:
        return sum(1 for w in todas if w in etiqueta) >= 2
    return True


def _url_real(href):
    """DuckDuckGo envuelve los enlaces: //duckduckgo.com/l/?uddg=<url>"""
    if "uddg=" in href:
        q = urllib.parse.parse_qs(urllib.parse.urlparse(href).query)
        if q.get("uddg"):
            return q["uddg"][0]
    if href.startswith("//"):
        return "https:" + href
    return href


def _resultados(pagina):
    salida = []
    for tag, titulo in re.findall(r'(<a[^>]*class="[^"]*result__a[^"]*"[^>]*>)(.*?)</a>',
                                  pagina, re.S):
        m = re.search(r'href="([^"]+)"', tag)
        if not m:
            continue
        url = _url_real(html.unescape(m.group(1)))
        titulo = html.unescape(re.sub(r"<[^>]+>", "", titulo)).strip()
        salida.append((url, titulo))
    return salida


def _resultados_detalle(pagina):
    """Como _resultados, pero con el texto descriptivo (snippet) de cada uno."""
    salida = []
    for bloque in re.split(r'class="[^"]*result__body', pagina)[1:]:
        m = re.search(r'(<a[^>]*class="[^"]*result__a[^"]*"[^>]*>)(.*?)</a>', bloque, re.S)
        if not m:
            continue
        h = re.search(r'href="([^"]+)"', m.group(1))
        if not h:
            continue
        sn = re.search(r'class="[^"]*result__snippet[^"]*"[^>]*>(.*?)</(?:a|div|td)>', bloque, re.S)
        limpiar = lambda x: re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", x))).strip()
        salida.append((_url_real(html.unescape(h.group(1))), limpiar(m.group(2)),
                       limpiar(sn.group(1)) if sn else ""))
    return salida


async def resultados(cliente, consulta, detalle=False):
    """Lista de (url, título) — o (url, título, snippet) con detalle=True.
    [] si falla o está en pausa."""
    global _PAUSA_HASTA
    if not cliente or time.time() < _PAUSA_HASTA:
        return []
    async with _LOCK:   # una búsqueda a la vez, con pausa entre ellas
        await asyncio.sleep(1.5 + random.random() * 1.5)
        try:
            r = await cliente.post(URL_DDG, data={"q": consulta, "kl": "es-es"},
                                   timeout=15, follow_redirects=True)
            pagina = r.text
        except Exception as e:
            log.info(f"    (búsqueda web falló: {e})")
            return []
    if r.status_code != 200 or "anomaly" in pagina.lower() or "captcha" in pagina.lower():
        _PAUSA_HASTA = time.time() + 600
        log.warning("  ⚠ El buscador web pidió verificación: pauso la búsqueda web 10 min "
                    "(lo demás sigue).")
        return []
    return _resultados_detalle(pagina) if detalle else _resultados(pagina)


PORTALES_EMPLEO = ("computrabajo", "elempleo", "indeed.", "linkedin.com/jobs", "infojobs",
                   "bumeran", "magneto365", "trabajando.", "opcionempleo", "jooble",
                   "glassdoor", "empleate", "hiring.cafe", "getonbrd", "tecnoempleo")
RE_ROL_MKT = re.compile(r"marketing|mercadeo|community manager|redes sociales|social media|"
                        r"dise[nñ]ador|contenido digital|e-?commerce|desarrollador web|"
                        r"p[aá]gina web|publicidad digital", re.I)


async def vacantes_marketing(cliente, nombre, destino):
    """Título de una vacante de marketing/digital publicada por el negocio, o ''."""
    from alojamientos import coincide
    ciudad = destino.split(",")[0].strip()
    consulta = (f'"{nombre}" empleo (marketing OR "community manager" OR "redes sociales" '
                f'OR diseñador) {ciudad}')
    for url, titulo, snippet in await resultados(cliente, consulta, detalle=True):
        if not any(p in url.lower() for p in PORTALES_EMPLEO):
            continue
        texto = f"{titulo} {snippet}"
        if RE_ROL_MKT.search(texto) and (coincide(nombre, titulo, 0.5) or
                                         nombre.lower() in texto.lower()):
            return titulo[:90]
    return ""


async def buscar(cliente, nombre, destino):
    """Devuelve {'sitio_web','instagram','facebook'} (vacíos si no hay coincidencia)."""
    from alojamientos import parecido
    res = {"sitio_web": "", "instagram": "", "facebook": ""}
    if not nombre:
        return res
    ciudad = destino.split(",")[0].strip()
    lista = await resultados(cliente, f'"{nombre}" {ciudad}')
    for url, titulo in lista[:10]:
        p = urllib.parse.urlparse(url)
        dom = p.netloc.lower().removeprefix("www.")
        if not dom:
            continue
        if "instagram.com" in dom:
            user = motor._limpiar_ig(p.path)
            if user and not res["instagram"] and (
                    dominio_coincide(nombre, user) or parecido(nombre, titulo) >= 0.6):
                res["instagram"] = "instagram.com/" + user
            continue
        if "facebook.com" in dom:
            user = motor._limpiar_fb(p.path)
            if user and not res["facebook"] and (
                    dominio_coincide(nombre, user) or parecido(nombre, titulo) >= 0.6):
                res["facebook"] = "facebook.com/" + user
            continue
        if any(a in dom for a in AGREGADORES):
            continue
        # por título solo se acepta la portada (evita blogs y reseñas de terceros)
        partes = [x for x in p.path.split("/") if x]
        es_portada = not partes or (len(partes) == 1 and len(partes[0]) <= 5)
        if not res["sitio_web"] and (dominio_coincide(nombre, dom) or (es_portada and
                parecido(nombre, titulo.split("|")[0].split(" - ")[0]) >= 0.75)):
            res["sitio_web"] = f"{p.scheme or 'https'}://{p.netloc}"
    return res
