"""
============================================================
 ALOJAMIENTOS · Booking / Airbnb  +  contactos desde Google Maps
============================================================
Orquesta las fuentes de alojamiento pet-friendly:

  FASE 1  Booking/Airbnb → lista de fichas por destino.
  FASE 2  Por cada ficha:
            a) datos del alojamiento (nombre, tipo, política de mascotas…)
            b) se busca el MISMO negocio en Google Maps para conseguir
               teléfono, WhatsApp, web (y desde la web: email y redes)
            c) verificación, score y guardado (igual que Google Maps)

Objetivo: armar la lista para CONTACTAR a los dueños y pedirles permiso
antes de publicarlos en el sitio. Nada se publica desde aquí.

Privacidad: en Airbnb solo se buscan contactos de anfitriones que son
empresas/administradores (tienen varios anuncios). A los particulares
no se les buscan datos personales; quedan con el enlace del anuncio.
"""
import re
import random
import asyncio
import difflib
import unicodedata
import urllib.parse

import scraper_google_maps as motor
import verificacion
import scraper_booking
import scraper_airbnb
import busqueda_web

log = motor.log

FUENTES = {"booking": ("Booking", scraper_booking),
           "airbnb": ("Airbnb", scraper_airbnb)}

# palabras que no ayudan a comparar nombres de alojamientos
GENERICAS = {"hotel", "hostal", "hostel", "apartahotel", "aparthotel", "apartamento",
             "apartamentos", "apartment", "apartments", "suites", "suite", "resort",
             "inn", "boutique", "the", "by", "de", "del", "la", "el", "los", "las",
             "y", "and", "en", "at", "rd", "santo", "domingo", "spa", "villa"}


# ------------------------------------------------------------
#  utilidades
# ------------------------------------------------------------
def _norm(t):
    t = unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9 ]", " ", t.lower())


def parecido(a, b):
    """0..1 — qué tan probable es que dos nombres sean el mismo negocio."""
    na, nb = _norm(a), _norm(b)
    ta = {w for w in na.split() if w not in GENERICAS and len(w) > 1}
    tb = {w for w in nb.split() if w not in GENERICAS and len(w) > 1}
    tokens = len(ta & tb) / min(len(ta), len(tb)) if ta and tb else 0
    seq = difflib.SequenceMatcher(None, " ".join(sorted(ta)), " ".join(sorted(tb))).ratio()
    return max(tokens, seq)


def coincide(buscado, encontrado, umbral=0.6):
    """Como parecido(), pero exige casi igualdad si el nombre buscado tiene una
    sola palabra clave ("Juan", "Mirador"): evita emparejar con cualquier negocio
    que la contenga ("Ferretería Juan")."""
    clave = [w for w in _norm(buscado).split() if w not in GENERICAS and len(w) > 1]
    if len(clave) <= 1:
        otra = [w for w in _norm(encontrado).split() if w not in GENERICAS and len(w) > 1]
        if clave and set(otra) == set(clave):   # "Mirador Apartamentos" ↔ "Apartamentos Mirador"
            return True
        a = " ".join(_norm(buscado).split())
        b = " ".join(_norm(encontrado).split())
        return difflib.SequenceMatcher(None, a, b).ratio() >= 0.85
    return parecido(buscado, encontrado) >= umbral


def nombre_canonico(fuente, destino):
    return f"{FUENTES[fuente][0]} - {destino.split(',')[0].strip()}"


def fila_vacia():
    return {k: "" for k in motor.CAMPOS}


async def bloqueo_plataforma(page):
    url = (page.url or "").lower()
    if any(x in url for x in ("captcha", "/challenge", "/sorry/")):
        return True
    try:
        if await page.query_selector('iframe[src*="captcha"], #px-captcha, '
                                     'iframe[title*="challenge"], #challenge-form'):
            return True
        titulo = (await page.title() or "").lower()
        if any(x in titulo for x in ("access denied", "acceso denegado",
                                     "just a moment", "verifica", "verify")):
            return True
    except Exception:
        pass
    return False


async def manejar_bloqueo_plataforma(page, cfg, nombre):
    headless = cfg["rendimiento"].get("headless", False)
    enfriamiento = cfg["rendimiento"].get("enfriamiento_seg", 180)
    log.warning("=" * 55)
    log.warning(f"⚠️  {nombre} mostró una verificación anti-robots.")
    if not headless:
        log.warning("   Resuélvela en la ventana del navegador. Espero hasta 3 min...")
        for _ in range(90):
            await page.wait_for_timeout(2000)
            if not await bloqueo_plataforma(page):
                log.info("   ✓ Resuelto, continuando.")
                return True
        return False
    log.warning(f"   Modo oculto: enfriando {enfriamiento}s.")
    await page.wait_for_timeout(enfriamiento * 1000)
    return not await bloqueo_plataforma(page)


# ------------------------------------------------------------
#  búsqueda del mismo negocio en Google Maps
# ------------------------------------------------------------
async def buscar_en_maps(page, nombre, destino, coordenadas="", umbral=0.6):
    """Devuelve la URL de la ficha de Maps que coincide, None, o 'BLOQUEO'."""
    q = urllib.parse.quote_plus(f"{nombre} {destino}".strip())
    if coordenadas and "," in coordenadas:
        lat, lng = coordenadas.split(",")[:2]
        url = f"https://www.google.com/maps/search/{q}/@{lat},{lng},16z?hl=es"
    else:
        url = f"https://www.google.com/maps/search/{q}?hl=es"
    await page.goto(url, wait_until="domcontentloaded")
    await motor.aceptar_consentimiento(page)
    if await motor.detectar_bloqueo(page):
        return "BLOQUEO"
    await page.wait_for_timeout(2200 + random.randint(0, 600))

    # a) Maps abrió directamente una ficha
    if "/maps/place/" in page.url:
        h1 = await motor._texto(page, ["h1.DUwDvf", "h1.fontHeadlineLarge", "h1"])
        if h1 and coincide(nombre, h1, umbral):
            return page.url
        return None

    # b) lista de resultados: elige el más parecido entre los primeros
    try:
        await page.wait_for_selector("a.hfpxzc", timeout=8000, state="attached")
    except Exception:
        return None
    mejor, mejor_p = None, 0
    for c in (await page.query_selector_all("a.hfpxzc"))[:5]:
        etiqueta = await c.get_attribute("aria-label") or ""
        if not coincide(nombre, etiqueta, umbral):
            continue
        p = parecido(nombre, etiqueta)
        if p > mejor_p:
            mejor, mejor_p = await c.get_attribute("href"), p
    return mejor


# ------------------------------------------------------------
#  FASE 1
# ------------------------------------------------------------
async def worker_fase1(page, cola, acumulado, lock, cfg, fuente):
    nombre_f, mod = FUENTES[fuente]
    b = cfg["busqueda"]
    target = int(b.get("target_por_nicho", 50))
    solo_mascotas = b.get("solo_mascotas", True)
    reintentos = cfg["rendimiento"].get("reintentos", 3)
    while not motor.PARAR.is_set():
        try:
            canonico, destino = cola.get_nowait()
        except asyncio.QueueEmpty:
            return
        items = await motor.con_reintentos(
            lambda: mod.recolectar(page, destino, target + 10, solo_mascotas),
            reintentos, f"{nombre_f}/{destino}")
        if not items and await bloqueo_plataforma(page):
            if await manejar_bloqueo_plataforma(page, cfg, nombre_f):
                items = await motor.con_reintentos(
                    lambda: mod.recolectar(page, destino, target + 10, solo_mascotas),
                    reintentos, f"{nombre_f}/{destino}")
        async with lock:
            slot = acumulado[canonico]
            for it in items or []:
                k = mod.clave(it["url"])
                if k not in slot["claves"] and len(slot["items"]) < target:
                    slot["claves"].add(k)
                    slot["items"].append((it, destino))
            log.info(f"  [{canonico}] {len(slot['items'])} fichas encontradas")
        cola.task_done()


# ------------------------------------------------------------
#  FASE 2
# ------------------------------------------------------------
async def _contactos_desde_maps(page, cfg, datos, nombre_busqueda, destino, canonico):
    href = await buscar_en_maps(page, nombre_busqueda, destino, datos.get("coordenadas"))
    if href == "BLOQUEO":
        if not await motor.manejar_bloqueo(page, cfg):
            return
        href = await buscar_en_maps(page, nombre_busqueda, destino,
                                    datos.get("coordenadas"))
    if not href or href == "BLOQUEO":
        datos["coincidencia_maps"] = "no encontrado"
        return False
    m = await motor.con_reintentos(
        lambda: motor.extraer_negocio(page, href, canonico, destino),
        cfg["rendimiento"].get("reintentos", 3), "maps")
    if not m:
        datos["coincidencia_maps"] = "no encontrado"
        return False
    for k in ("telefono", "whatsapp", "sitio_web", "instagram", "facebook",
              "horario", "direccion", "coordenadas"):
        if m.get(k) and not datos.get(k):
            datos[k] = m[k]
    if m.get("calificacion"):
        datos["calificacion"] = m["calificacion"]
    if m.get("resenas"):
        datos["resenas"] = m["resenas"]
    datos["url_maps"] = m.get("url_maps") or href
    datos["coincidencia_maps"] = m.get("nombre") or "sí"
    return True


async def worker_fase2(page, cola, escritor, lock, cliente, cfg, fuente, hosts_vistos):
    nombre_f, mod = FUENTES[fuente]
    reintentos = cfg["rendimiento"].get("reintentos", 3)
    ex = cfg["extraccion"]
    quiere_email = ex.get("extraer_email", True)
    quiere_redes = ex.get("extraer_redes", True)
    timeout_web = ex.get("timeout_web_seg", 10)
    usar_maps = ex.get("buscar_en_maps", True)
    usar_web = ex.get("busqueda_web", True)
    min_anuncios = int(cfg["busqueda"].get("airbnb_min_anuncios", 3) or 0)

    while not motor.PARAR.is_set():
        try:
            canonico, item, destino = cola.get_nowait()
        except asyncio.QueueEmpty:
            return
        try:
            if escritor.ya_existe(item["url"]):
                continue
            ficha = await motor.con_reintentos(lambda: mod.extraer(page, item["url"]),
                                               reintentos, f"{nombre_f} ficha")
            if not ficha and await bloqueo_plataforma(page):
                if await manejar_bloqueo_plataforma(page, cfg, nombre_f):
                    ficha = await motor.con_reintentos(
                        lambda: mod.extraer(page, item["url"]), reintentos,
                        f"{nombre_f} ficha")
            if not ficha:
                continue

            datos = fila_vacia()
            datos.update({k: v for k, v in ficha.items() if k in datos})
            datos["fuente"] = nombre_f
            datos["zona"] = destino
            datos["categoria"] = ficha.get("tipo_alojamiento") or "Alojamiento"

            buscar, nombre_busqueda = usar_maps, ficha["nombre"]
            if fuente == "airbnb":
                datos["anuncio"] = ficha["nombre"]
                perfil = ficha.get("perfil_anfitrion", "")
                # un mismo administrador suele tener muchos anuncios: un solo lead
                async with lock:
                    repetido = bool(perfil) and (perfil in hosts_vistos
                                                 or escritor.ya_existe(perfil))
                    if perfil:
                        hosts_vistos.add(perfil)
                if repetido:
                    log.info(f"  [{canonico}] ↷ otro anuncio del mismo anfitrión "
                             f"({ficha.get('anfitrion') or perfil}), se omite")
                    continue
                if not datos.get("anuncios_anfitrion") and perfil:
                    datos["anuncios_anfitrion"] = await mod.contar_anuncios(page, perfil)
                try:
                    n_anuncios = int(datos.get("anuncios_anfitrion") or 0)
                except ValueError:
                    n_anuncios = 0
                anfitrion = ficha.get("anfitrion", "")
                if anfitrion:
                    datos["nombre"] = anfitrion
                nombre_busqueda = anfitrion
                empresa = mod.parece_empresa(anfitrion)
                if not anfitrion:
                    motivo = "no se pudo leer el anfitrión"
                elif n_anuncios >= min_anuncios:
                    motivo = f"{n_anuncios} anuncios → administrador"
                elif empresa:
                    motivo = "nombre de empresa"
                elif not datos.get("anuncios_anfitrion"):
                    motivo = "particular (no se pudo contar sus anuncios)"
                else:
                    motivo = f"particular ({n_anuncios} anuncio/s)"
                if not anfitrion or (n_anuncios < min_anuncios and not empresa):
                    buscar = False
                    datos["contactar_via"] = "Airbnb (anfitrión particular)"
                log.info(f"    anfitrión '{anfitrion or '?'}': {motivo}"
                         f"{' → se buscan contactos' if buscar else ' → solo enlace'}")

            origen = []
            if datos.get("telefono"):
                origen.append(f"Ficha {nombre_f}")
            # nombres a probar: el del alojamiento y, si existe, el de su gestor
            candidatos = [nombre_busqueda] if nombre_busqueda else []
            gestor = datos.get("gestor", "")
            if gestor and gestor != "Particular" and gestor not in candidatos:
                candidatos.append(gestor)

            if buscar and usar_maps:
                for cand in candidatos:
                    if motor.PARAR.is_set():
                        break
                    if await _contactos_desde_maps(page, cfg, datos, cand,
                                                   destino, canonico):
                        origen.append("Google Maps" + (" (gestor)" if cand == gestor else ""))
                        break

            # una "web" que en realidad es Booking/Expedia/etc. no sirve para contactar
            if datos.get("sitio_web") and any(a in datos["sitio_web"].lower()
                                              for a in busqueda_web.AGREGADORES):
                datos["sitio_web"] = ""
            # respaldo: si no hay web, buscar sitio oficial / Instagram / Facebook
            if buscar and usar_web and not datos.get("sitio_web") and cliente:
                for cand in candidatos:
                    w = await busqueda_web.buscar(cliente, cand, destino)
                    hallado = False
                    for k, v in w.items():
                        if v and not datos.get(k):
                            datos[k] = v
                            hallado = True
                    if hallado:
                        origen.append("Búsqueda web" + (" (gestor)" if cand == gestor else ""))
                    if datos.get("sitio_web"):
                        break

            if not datos.get("calificacion"):
                datos["calificacion"] = ficha.get("_cal5", "")
            if not datos.get("url_maps"):
                # la interfaz usa url_maps como identificador del lead
                datos["url_maps"] = datos["url_fuente"]

            if (quiere_email or quiere_redes) and datos["sitio_web"] and cliente:
                cont = await motor.extraer_contactos(cliente, datos["sitio_web"],
                                                     timeout_web, quiere_redes)
                nuevos = False
                for k, v in cont.items():
                    if v and not datos.get(k):
                        datos[k] = v
                        nuevos = True
                if nuevos:
                    origen.append("Web del negocio")
            datos["origen_contacto"] = " + ".join(dict.fromkeys(origen))
            datos["sin_web"] = "" if datos["sitio_web"] else "SÍ"
            verificacion.enriquecer(datos)
            if datos["sitio_web"] and cliente:
                activa = await verificacion.web_responde(cliente, datos["sitio_web"])
                datos["web_activa"] = "sí" if activa else ("no" if activa is False else "")
            if not datos.get("contactar_via"):
                datos["contactar_via"] = ("WhatsApp" if datos["whatsapp"] else
                                          "Teléfono" if datos["telefono"] else
                                          "Email" if datos["email"] else
                                          "Redes" if (datos["instagram"] or datos["facebook"])
                                          else f"{nombre_f} (sin contacto directo)")
            datos["score"] = motor.calcular_score(datos)

            async with lock:
                escritor.escribir(canonico, datos)
                n, total = escritor.conteo[canonico], escritor.total
                motor.PROGRESO["total"] = total
            if motor.ON_LEAD:
                try:
                    motor.ON_LEAD(dict(datos, _nicho=canonico))
                except Exception:
                    pass
            marca = "🟢" if datos["score"] >= 5 else "🟡" if datos["score"] >= 3 else "⚪"
            log.info(f"  [{canonico}] {n}. {marca} {datos['nombre']} "
                     f"(score {datos['score']}, contacto: {datos['contactar_via']})")
            base = 900 + random.randint(0, 900)
            await page.wait_for_timeout(base * 3 if motor.LENTO else base)
        finally:
            cola.task_done()


# ------------------------------------------------------------
#  entrada desde motor.run()
# ------------------------------------------------------------
async def ejecutar(cfg, paginas, escritor, cliente):
    b = cfg["busqueda"]
    fuente = b.get("fuente", "booking")
    if fuente not in FUENTES:
        raise ValueError(f"Fuente desconocida: {fuente}")
    destinos = [d.strip() for d in b.get("destinos", []) if str(d).strip()]
    if not destinos:
        log.error("Agrega al menos un destino (ej: Santo Domingo, República Dominicana).")
        return
    if cfg["rendimiento"].get("modo_prueba"):
        destinos = destinos[:1]

    lock = asyncio.Lock()
    acumulado = {nombre_canonico(fuente, d): {"items": [], "claves": set()}
                 for d in destinos}

    nombre_f = FUENTES[fuente][0]
    log.info(f"=== FASE 1: {nombre_f} · {len(destinos)} destino(s)"
             f"{' · solo con mascotas' if b.get('solo_mascotas', True) else ''} ===")
    cola1 = asyncio.Queue()
    for d in destinos:
        cola1.put_nowait((nombre_canonico(fuente, d), d))
    await asyncio.gather(*[worker_fase1(pg, cola1, acumulado, lock, cfg, fuente)
                           for pg in paginas], return_exceptions=True)
    if motor.PARAR.is_set():
        return

    log.info(f"=== FASE 2: fichas de {nombre_f} + contactos en Google Maps ===")
    cola2 = asyncio.Queue()
    for canonico, slot in acumulado.items():
        for it, d in slot["items"]:
            cola2.put_nowait((canonico, it, d))
    hosts_vistos = set()
    propio = None
    if cliente is None and cfg["extraccion"].get("busqueda_web", True):
        import httpx
        cliente = propio = httpx.AsyncClient(headers={"User-Agent": motor.USER_AGENT},
                                             verify=False)
    try:
        res = await asyncio.gather(*[worker_fase2(pg, cola2, escritor, lock, cliente, cfg,
                                              fuente, hosts_vistos)
                                 for pg in paginas], return_exceptions=True)
    finally:
        if propio:
            await propio.aclose()
    for r in res:
        if isinstance(r, Exception):
            log.warning(f"Aviso en fase 2: {r}")
