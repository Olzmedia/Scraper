"""
============================================================
 FUENTE · Airbnb  (alojamientos que aceptan mascotas)
============================================================
Fase 1: busca un destino con el filtro de mascotas (pets=1) y junta
        los enlaces /rooms/<id>.
Fase 2: abre cada anuncio y saca título, tipo, anfitrión, si es
        Superanfitrión, cuántos anuncios tiene, calificación, reseñas
        y coordenadas aproximadas.

Airbnb NO publica teléfono ni email del anfitrión. Por eso:
  · Si el anfitrión es una empresa o administrador (tiene varios
    anuncios), se busca su nombre en Google Maps para conseguir
    el contacto comercial (ver alojamientos.py).
  · Si es una persona con 1-2 anuncios, NO se buscan sus datos
    personales: el lead queda solo con el enlace del anuncio.

Airbnb cambia su HTML a menudo; por eso se lee primero el JSON que
viene dentro de la página y el texto visible, no clases CSS.
"""
import re
import json
import random
import urllib.parse

import scraper_google_maps as motor

log = motor.log

BASE = "https://www.airbnb.com"


def url_busqueda(destino, solo_mascotas=True):
    slug = urllib.parse.quote(destino.replace(", ", "--").replace(" ", "-"))
    q = {"adults": 1, "locale": "es"}
    if solo_mascotas:
        q["pets"] = 1
    return f"{BASE}/s/{slug}/homes?" + urllib.parse.urlencode(q)


def limpiar_url(href):
    m = re.search(r"/rooms/(?:plus/)?(\d+)", href or "")
    return f"{BASE}/rooms/{m.group(1)}" if m else ""


def clave(href):
    m = re.search(r"/rooms/(?:plus/)?(\d+)", href or "")
    return "airbnb:" + m.group(1) if m else href


async def cerrar_avisos(page):
    for sel in ['button:has-text("Aceptar todas")', 'button:has-text("Aceptar")',
                'button:has-text("Accept all")', 'button:has-text("OK")',
                'button[aria-label="Cerrar"]', 'button[aria-label="Close"]']:
        try:
            b = await page.query_selector(sel)
            if b and await b.is_visible():
                await b.click()
                await page.wait_for_timeout(500)
        except Exception:
            continue


async def recolectar(page, destino, faltan, solo_mascotas=True):
    await page.goto(url_busqueda(destino, solo_mascotas), wait_until="domcontentloaded")
    await page.wait_for_timeout(3000 + random.randint(0, 800))
    await cerrar_avisos(page)
    try:
        await page.wait_for_selector('a[href*="/rooms/"]', timeout=20000)
    except Exception:
        log.warning(f"  ⚠ Airbnb no mostró resultados para '{destino}' (url: {page.url})")
        return []

    vistos, salida, paginas = set(), [], 0
    while len(salida) < faltan and paginas < 15 and not motor.PARAR.is_set():
        await page.mouse.wheel(0, 3000)
        await page.wait_for_timeout(1500 + random.randint(0, 600))
        for h in await page.eval_on_selector_all(
                'a[href*="/rooms/"]', "els=>els.map(e=>e.getAttribute('href'))"):
            url = limpiar_url(h)
            k = clave(url)
            if url and k not in vistos:
                vistos.add(k)
                salida.append({"url": url, "nombre": ""})
        sig = None
        for sel in ['a[aria-label="Siguiente"]', 'a[aria-label="Next"]']:
            sig = await page.query_selector(sel)
            if sig:
                break
        if not sig:
            break
        await sig.click()
        paginas += 1
        await page.wait_for_timeout(2500 + random.randint(0, 900))
    return salida[:faltan]


def _buscar_claves(obj, nombres, max_res=5):
    """Busca recursivamente valores de ciertas claves en un JSON grande."""
    res, pila = {}, [obj]
    while pila:
        o = pila.pop()
        if isinstance(o, dict):
            for k, v in o.items():
                if k in nombres and k not in res and v not in (None, "", [], {}):
                    res[k] = v
                if isinstance(v, (dict, list)):
                    pila.append(v)
        elif isinstance(o, list):
            pila.extend(o)
        if len(res) >= max_res and all(n in res for n in nombres):
            break
    return res


async def extraer(page, url):
    await page.goto(url + "?locale=es", wait_until="domcontentloaded")
    await page.wait_for_timeout(3000 + random.randint(0, 800))
    await cerrar_avisos(page)

    html = await page.content()
    try:
        texto = await page.inner_text("body")
    except Exception:
        texto = ""

    titulo = await motor._texto(page, ["h1"])
    if not titulo:
        mt = re.search(r"<title>(.*?)</title>", html, re.S)
        titulo = re.sub(r"\s*[-·|]\s*Airbnb.*$", "", mt.group(1)).strip() if mt else ""
    if not titulo:
        return None

    # JSON embebido (data-deferred-state / niobe) → claves útiles
    datos_json = {}
    for txt in await page.eval_on_selector_all(
            'script[id^="data-deferred-state"], script[type="application/json"]',
            "els=>els.map(e=>e.textContent)"):
        try:
            datos_json.update(_buscar_claves(
                json.loads(txt), {"lat", "lng", "hostName", "isSuperhost",
                                  "listingsCount", "personCapacity",
                                  "roomTypeCategory", "visibleReviewCount"}))
        except Exception:
            continue

    coordenadas = ""
    if datos_json.get("lat") and datos_json.get("lng"):
        coordenadas = f"{datos_json['lat']},{datos_json['lng']}"
    else:
        m = re.search(r'"lat":\s*(-?\d+\.\d+),\s*"lng":\s*(-?\d+\.\d+)', html)
        if m:
            coordenadas = f"{m.group(1)},{m.group(2)}"

    anfitrion = str(datos_json.get("hostName") or "")
    if not anfitrion:
        m = re.search(r"(?:Anfitri[oó]n|Hosted by|Aloja)[:\s]+([^\n·,]{2,60})", texto)
        if m:
            anfitrion = m.group(1).strip()

    superh = datos_json.get("isSuperhost")
    if superh is None:
        superh = bool(re.search(r"Superanfitri[oó]n|Superhost", texto))

    cal, resenas = "", str(datos_json.get("visibleReviewCount") or "")
    m = re.search(r"(\d[.,]\d{1,2})\s*·\s*(\d[\d.,]*)\s*(?:reseñas|evaluaciones|reviews)",
                  texto)
    if m:
        cal = m.group(1).replace(",", ".")
        resenas = resenas or re.sub(r"[^\d]", "", m.group(2))
    else:
        m = re.search(r"(?:Calificaci[oó]n|Rated)\s*(\d[.,]\d{1,2})", texto)
        if m:
            cal = m.group(1).replace(",", ".")

    anuncios = str(datos_json.get("listingsCount") or "")
    perfil = await motor._attr(page, ['a[href*="/users/show/"]',
                                      'a[href*="/users/profile/"]'], "href")
    if perfil and perfil.startswith("/"):
        perfil = BASE + perfil

    tipo = str(datos_json.get("roomTypeCategory") or "")
    if not tipo:
        m = re.search(r"^(.{3,60}?)\s+(?:en|in)\s+.+$", texto.split("\n")[0] if texto else "")
        tipo = m.group(1) if m else ""

    mascotas = ""
    m = re.search(r"((?:No\s+se\s+admiten|Se\s+admiten)\s+mascotas[^\n]{0,80}|"
                  r"(?:Pets|Mascotas)\s+(?:allowed|permitidas)[^\n]{0,80})", texto, re.I)
    if m:
        mascotas = m.group(1).strip()

    return {
        "nombre": titulo,
        "tipo_alojamiento": tipo,
        "anfitrion": anfitrion,
        "superanfitrion": "sí" if superh else "",
        "anuncios_anfitrion": anuncios,
        "perfil_anfitrion": perfil,
        "coordenadas": coordenadas,
        "calificacion_fuente": cal,
        "_cal5": cal,
        "resenas": resenas,
        "mascotas": mascotas,
        "url_fuente": url,
        "_texto": texto[:20000],
    }


async def contar_anuncios(page, perfil_url):
    """Abre el perfil del anfitrión para saber cuántos anuncios tiene.
    1) busca el número en el texto ("12 anuncios", "Ver los 12 anuncios")
    2) si no aparece, cuenta los anuncios distintos enlazados en su perfil."""
    if not perfil_url:
        return ""
    try:
        await page.goto(perfil_url + ("&" if "?" in perfil_url else "?") + "locale=es",
                        wait_until="domcontentloaded")
        await page.wait_for_timeout(2500 + random.randint(0, 600))
        await cerrar_avisos(page)
        texto = await page.inner_text("body")
        for rx in (r"(?:Ver|Mostrar|Show)\s+(?:los|las|todos los|all)?\s*(\d+)\s+"
                   r"(?:anuncios|alojamientos|listings)",
                   r"(\d+)\s+(?:anuncios|alojamientos|listings)"):
            m = re.search(rx, texto, re.I)
            if m:
                return m.group(1)
        await page.mouse.wheel(0, 2500)
        await page.wait_for_timeout(1200)
        ids = {clave(h) for h in await page.eval_on_selector_all(
            'a[href*="/rooms/"]', "els=>els.map(e=>e.getAttribute('href'))") if clave(h)}
        return str(len(ids)) if ids else ""
    except Exception:
        return ""


# nombres de anfitrión que indican una empresa o administradora
RE_EMPRESA = re.compile(
    r"\b(rentals?|alquiler(?:es)?|rentas?|administra\w*|gesti[oó]n|apartamentos?|apartahotel|stays?|homes?|propert(?:y|ies)|management|managers?|apartments?|"
    r"aptos?|villas?|suites|realty|real\s+estate|inmobiliaria|bienes\s+ra[ií]ces|"
    r"group|grupo|s\.?\s?r\.?\s?l\.?|s\.?a\.?s\.?|inc\.?|llc|hospitality|"
    r"vacation|vacacional(?:es)?|hosting|collection|residences?|residencial|condos?|"
    r"travel|tours|hotel|hostal|boutique|lofts?|estudios?|living|hub|team|equipo)\b",
    re.I)


def parece_empresa(nombre):
    """Heurística: ¿el nombre del anfitrión es de una empresa y no de una persona?"""
    n = (nombre or "").strip()
    if not n:
        return False
    if RE_EMPRESA.search(n):
        return True
    # "Caribe Stays", "PuntaCanaHosts": varias mayúsculas internas o dígitos
    return bool(re.search(r"\d", n)) or bool(re.search(r"[a-z][A-Z]", n))
