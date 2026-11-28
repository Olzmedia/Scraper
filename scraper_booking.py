"""
============================================================
 FUENTE · Booking.com  (alojamientos que aceptan mascotas)
============================================================
Fase 1: busca un destino en Booking con el filtro "Se admiten mascotas"
        y junta los enlaces de las fichas.
Fase 2: abre cada ficha y saca nombre, tipo, dirección, coordenadas,
        estrellas, puntuación, reseñas y la política de mascotas.

Booking casi nunca muestra teléfono ni email: esos datos se buscan
después en Google Maps (ver alojamientos.py).

Los selectores de Booking cambian con el tiempo. Se usan, en este orden:
  1) los datos estructurados JSON-LD de la página (los más estables),
  2) atributos data-testid,
  3) expresiones regulares sobre el texto visible.
Si dejan de funcionar, corre:  python diagnostico.py --booking "Santo Domingo"
"""
import re
import json
import random
import urllib.parse

import scraper_google_maps as motor

log = motor.log

BASE = "https://www.booking.com"
# "hotelfacility=4" es el filtro de Booking para "Se admiten mascotas".
FILTRO_MASCOTAS = "hotelfacility%3D4"

RE_MASCOTAS = re.compile(
    r"((?:No\s+)?se\s+admiten\s+mascotas[^.\n]{0,160}|"
    r"Mascotas[:\s][^\n]{0,160}|"
    r"Pets?\s+(?:are\s+)?(?:not\s+)?allowed[^.\n]{0,160})",
    re.IGNORECASE)


# "Gestionado por …" / datos legales del anfitrión profesional
RE_EMPRESA = re.compile(r"(?:Nombre (?:de la empresa|comercial)|Company name|"
                        r"Razón social)\s*[:\n]\s*([^\n]{2,80})", re.I)
RE_GESTOR = re.compile(r"(?:Gestionado|Administrado|Operado|Managed|Operated)\s+(?:por|by)"
                       r"\s*[:\n]?\s*([^\n]{2,60})", re.I)
GESTOR_GENERICO = ("particular", "private", "anfitrión", "anfitrion", "host",
                   "profesional", "professional", "una empresa", "a company",
                   "booking", "propiedad", "property")


def extraer_gestor(texto):
    """Devuelve (nombre_gestor, es_particular)."""
    es_particular = bool(re.search(r"(?:Gestionado|Managed)\s+(?:por|by)\s+(?:un|una|a)\s+"
                                   r"(?:anfitri[oó]n\s+)?(?:particular|private)", texto, re.I))
    for rx in (RE_EMPRESA, RE_GESTOR):
        for m in rx.finditer(texto):
            g = re.sub(r"\s+", " ", m.group(1)).strip(" .:-·|")
            if len(g) >= 3 and not any(x in g.lower() for x in GESTOR_GENERICO):
                return g, es_particular
    return "", es_particular


def url_busqueda(destino, solo_mascotas=True, offset=0):
    q = {"ss": destino, "lang": "es", "group_adults": 2, "no_rooms": 1}
    url = f"{BASE}/searchresults.es.html?" + urllib.parse.urlencode(q)
    if solo_mascotas:
        url += "&nflt=" + FILTRO_MASCOTAS
    if offset:
        url += f"&offset={offset}"
    return url


def limpiar_url_ficha(href):
    """Quita los parámetros de sesión: deja https://www.booking.com/hotel/do/x.es.html"""
    if not href:
        return ""
    if href.startswith("/"):
        href = BASE + href
    href = href.split("?")[0].split("#")[0]
    return href


def clave(href):
    m = re.search(r"/hotel/([a-z]{2}/[^./?#]+)", href or "")
    return "booking:" + m.group(1) if m else href


async def cerrar_avisos(page):
    """Cookies y la ventana de 'inicia sesión' que tapa los resultados."""
    for sel in ["#onetrust-accept-btn-handler",
                'button:has-text("Aceptar")',
                'button[aria-label*="Ignorar"]',
                'button[aria-label*="Dismiss"]']:
        try:
            b = await page.query_selector(sel)
            if b and await b.is_visible():
                await b.click()
                await page.wait_for_timeout(500)
        except Exception:
            continue
    try:
        await page.keyboard.press("Escape")
    except Exception:
        pass


async def recolectar(page, destino, faltan, solo_mascotas=True):
    """Devuelve una lista de dicts {url, nombre, tipo} desde los resultados."""
    await page.goto(url_busqueda(destino, solo_mascotas), wait_until="domcontentloaded")
    await page.wait_for_timeout(2500 + random.randint(0, 800))
    await cerrar_avisos(page)
    try:
        await page.wait_for_selector('[data-testid="property-card"]', timeout=20000)
    except Exception:
        log.warning(f"  ⚠ Booking no mostró resultados para '{destino}' "
                    f"(url: {page.url})")
        await motor_captura(page, "booking_sin_lista")
        return []

    vistos, salida, quietos = set(), [], 0
    while len(salida) < faltan and quietos < 4 and not motor.PARAR.is_set():
        antes = len(salida)
        tarjetas = await page.query_selector_all('[data-testid="property-card"]')
        for t in tarjetas:
            a = await t.query_selector('a[data-testid="title-link"]') or \
                await t.query_selector('a[href*="/hotel/"]')
            if not a:
                continue
            url = limpiar_url_ficha(await a.get_attribute("href"))
            k = clave(url)
            if not url or k in vistos:
                continue
            vistos.add(k)
            nombre = ""
            el = await t.query_selector('[data-testid="title"]')
            if el:
                nombre = (await el.inner_text()).strip()
            salida.append({"url": url, "nombre": nombre})
        # más resultados: scroll + botón "Cargar más resultados"
        await page.mouse.wheel(0, 2500)
        await page.wait_for_timeout(1200 + random.randint(0, 700))
        for sel in ['button:has-text("Cargar más resultados")',
                    'button:has-text("Load more results")']:
            try:
                b = await page.query_selector(sel)
                if b and await b.is_visible():
                    await b.click()
                    await page.wait_for_timeout(2000)
                    break
            except Exception:
                continue
        quietos = quietos + 1 if len(salida) == antes else 0
    return salida[:faltan]


def _jsonld_hotel(bloques):
    """Busca el objeto tipo Hotel/LodgingBusiness dentro de los JSON-LD."""
    tipos = {"hotel", "lodgingbusiness", "hostel", "motel", "resort",
             "bedandbreakfast", "apartment", "vacationrental"}
    for txt in bloques:
        try:
            data = json.loads(txt)
        except Exception:
            continue
        pila = data if isinstance(data, list) else [data]
        while pila:
            o = pila.pop()
            if isinstance(o, dict):
                t = o.get("@type")
                t = t[0] if isinstance(t, list) and t else t
                if isinstance(t, str) and t.lower() in tipos:
                    return o
                pila.extend(v for v in o.values() if isinstance(v, (dict, list)))
            elif isinstance(o, list):
                pila.extend(o)
    return {}


async def extraer(page, url):
    """Datos de una ficha de Booking. Devuelve dict o None."""
    await page.goto(url + "?lang=es", wait_until="domcontentloaded")
    await page.wait_for_timeout(1500 + random.randint(0, 600))
    await cerrar_avisos(page)

    bloques = await page.eval_on_selector_all(
        'script[type="application/ld+json"]', "els=>els.map(e=>e.textContent)")
    h = _jsonld_hotel(bloques)

    nombre = (h.get("name") or "").strip()
    if not nombre:
        nombre = await motor._texto(page, ['[data-testid="property-name"]',
                                           "h2.pp-header__title", "h2", "h1"])
    if not nombre:
        return None

    tipo = h.get("@type") or ""
    if isinstance(tipo, list):
        tipo = tipo[0] if tipo else ""

    direccion = ""
    adr = h.get("address")
    if isinstance(adr, dict):
        partes = [adr.get("streetAddress"), adr.get("addressLocality"),
                  adr.get("addressRegion"), adr.get("addressCountry")]
        direccion = ", ".join(p if isinstance(p, str) else (p or {}).get("name", "")
                              for p in partes if p)
    elif isinstance(adr, str):
        direccion = adr
    if not direccion:
        direccion = await motor._texto(page, [
            '[data-testid="PropertyHeaderAddressDesktop-wrapper"]',
            '[data-node_tt_id="location_score_tooltip"]',
            "span.hp_address_subtitle"])

    coordenadas = ""
    latlng = await motor._attr(page, ["[data-atlas-latlng]"], "data-atlas-latlng")
    if latlng and "," in latlng:
        coordenadas = latlng.replace(" ", "")
    else:
        geo = h.get("geo") or {}
        if geo.get("latitude") and geo.get("longitude"):
            coordenadas = f"{geo['latitude']},{geo['longitude']}"
        else:
            html = await page.content()
            m = re.search(r"b_map_center_latitude\s*=\s*(-?\d+\.\d+).*?"
                          r"b_map_center_longitude\s*=\s*(-?\d+\.\d+)", html, re.S)
            if m:
                coordenadas = f"{m.group(1)},{m.group(2)}"

    puntuacion, resenas = "", ""
    ar = h.get("aggregateRating") or {}
    if ar:
        puntuacion = str(ar.get("ratingValue") or "")
        resenas = str(ar.get("reviewCount") or ar.get("ratingCount") or "")

    estrellas = ""
    sr = h.get("starRating")
    if isinstance(sr, dict):
        estrellas = str(sr.get("ratingValue") or "")
    if not estrellas:
        n = await page.query_selector_all('[data-testid="rating-stars"] span, '
                                          '[data-testid="rating-squares"] span')
        if n:
            estrellas = str(len(n))

    texto = ""
    try:
        texto = await page.inner_text("body")
    except Exception:
        pass
    mascotas = ""
    m = RE_MASCOTAS.search(texto)
    if m:
        mascotas = re.sub(r"\s+", " ", m.group(1)).strip()

    gestor, es_particular = extraer_gestor(texto)

    # algunas fichas sí publican web o teléfono en la descripción
    tel = ""
    mt = re.search(r"(?:\+?1[\s\-.]?)?\(?(809|829|849)\)?[\s\-.]?\d{3}[\s\-.]?\d{4}", texto)
    if mt:
        tel = motor.normalizar_tel(mt.group(0))

    return {
        "nombre": nombre,
        "tipo_alojamiento": str(tipo),
        "direccion": direccion,
        "coordenadas": coordenadas,
        "estrellas": estrellas,
        "calificacion_fuente": f"{puntuacion}/10" if puntuacion else "",
        "_cal5": _a_escala5(puntuacion),
        "resenas": resenas,
        "mascotas": mascotas,
        "telefono": tel,
        "gestor": gestor or ("Particular" if es_particular else ""),
        "url_fuente": url,
        "_texto": texto[:20000],
    }


def _a_escala5(p):
    try:
        v = float(str(p).replace(",", "."))
        return f"{v / 2:.1f}" if v > 5 else f"{v:.1f}"
    except Exception:
        return ""


async def motor_captura(page, prefijo):
    import os, time
    try:
        dbg = os.path.join(motor.dir_datos(), "debug")
        os.makedirs(dbg, exist_ok=True)
        await page.screenshot(path=os.path.join(dbg, f"{prefijo}_{int(time.time())}.png"))
    except Exception:
        pass
