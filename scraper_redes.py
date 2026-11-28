"""
============================================================
 FUENTE · Instagram / Facebook  (negocios que viven en redes)
============================================================
Muchos negocios pequeños no tienen página web: venden por Instagram o
Facebook con el WhatsApp en la descripción. Son clientes ideales para
quien ofrece páginas web, tiendas virtuales o chatbots.

Cómo funciona (sin iniciar sesión en Instagram ni en Facebook):
  1) Se busca en la web 'site:instagram.com <nicho> <ciudad>' (y Facebook).
  2) De cada resultado se toma el perfil de negocio y el texto que el
     buscador muestra de su descripción: ahí suelen estar el WhatsApp,
     el teléfono, el correo o el enlace a su web.
  3) Si falta el teléfono se busca el negocio en Google Maps; si tiene web,
     se sacan sus contactos y se audita como en las demás fuentes.

Solo se toman perfiles que parecen de negocio (el texto menciona el nicho
o palabras como pedidos, envíos, citas, reservas, tienda…). Los perfiles
personales de Facebook (/people/, profile.php) se descartan.
"""
import re
import random
import asyncio
import urllib.parse

import scraper_google_maps as motor
import verificacion
import busqueda_web
import auditoria_web
import telefonos

log = motor.log

REDES = {"instagram": "instagram.com", "facebook": "facebook.com"}
NO_PERFIL_IG = {"p", "reel", "reels", "explore", "stories", "tv", "accounts", "about",
                "directory", "legal", "web", "developer", "popular"}
NO_PERFIL_FB = {"groups", "events", "watch", "marketplace", "people", "profile.php",
                "photo", "photo.php", "photos", "posts", "story.php", "login", "share",
                "hashtag", "pages", "permalink.php", "reel", "videos", "help", "gaming"}
PALABRAS_NEGOCIO = re.compile(
    r"pedidos|env[ií]os|domicilio|citas|reservas|tienda|ventas|venta de|servicio|"
    r"whatsapp|wa\.me|cotiza|horario|local|cl[ií]nica|consultorio|estudio|taller|"
    r"agencia|restaurante|caf[eé]|spa|sal[oó]n|boutique|distribuidor|mayorista|"
    r"emprendimiento|negocio|empresa|oficial|showroom|delivery|precios|cat[aá]logo",
    re.I)
RE_FONO = re.compile(r"(?:\+|00)?\d[\d\s().\-]{6,16}\d")
RE_DOMINIO = re.compile(r"\b((?:www\.)?[a-z0-9][a-z0-9\-]{1,40}\.(?:com\.co|com\.pa|com\.ve|"
                        r"com\.do|com\.es|com|co|net|org|es|pa|ve|do|store|shop|online|"
                        r"site|tienda))\b", re.I)
DOMINIOS_NO_WEB = ("instagram.", "facebook.", "fb.", "linktr.ee", "wa.me", "whatsapp.",
                   "tiktok.", "youtube.", "gmail.", "hotmail.", "outlook.", "yahoo.",
                   "linkin.bio", "beacons.ai", "bio.link")


def perfil_de(url, red):
    """Devuelve el usuario/página si la URL es un perfil de negocio; si no, ''."""
    p = urllib.parse.urlparse(url)
    partes = [x for x in p.path.split("/") if x]
    if not partes:
        return ""
    u = partes[0]
    if red == "instagram":
        return "" if u.lower() in NO_PERFIL_IG else motor._limpiar_ig("/" + u)
    if u.lower() in NO_PERFIL_FB or u.endswith(".php"):
        return ""
    return motor._limpiar_fb("/" + u)


def nombre_de_titulo(titulo, usuario):
    t = titulo or ""
    t = re.split(r"\s*\(@", t)[0]
    t = re.split(r"\s+[•|·]\s+|\s+-\s+Facebook|\s+\|\s+Facebook", t)[0]
    t = re.sub(r"\s*\|\s*.*$", "", t).strip(" -|•")
    if not t or t.lower() in ("instagram", "facebook", "log in", "iniciar sesión"):
        t = usuario
    return t[:100]


def contactos_de_texto(texto, pais):
    """WhatsApp, teléfono, correo y web que aparecen en la descripción."""
    res = {"whatsapp": "", "telefono": "", "email": "", "sitio_web": ""}
    m = motor.RE_WA.search(texto)
    if m:
        res["whatsapp"] = telefonos.normalizar(m.group(1), pais)
    m = motor.RE_EMAIL.search(texto)
    if m and not any(x in m.group(0).lower() for x in motor.EMAIL_BASURA):
        res["email"] = m.group(0)
    for f in RE_FONO.findall(texto):
        n = telefonos.normalizar(f, pais)
        if n.startswith("+"):
            # "WhatsApp 300 123 4567" → WhatsApp; si no, teléfono
            idx = texto.find(f)
            cerca = texto[max(0, idx - 25):idx].lower()
            if ("whats" in cerca or "wsp" in cerca or "wa " in cerca) and not res["whatsapp"]:
                res["whatsapp"] = n
            elif not res["telefono"]:
                res["telefono"] = n
    for d in RE_DOMINIO.findall(texto):
        dl = d.lower()
        if not any(x in dl for x in DOMINIOS_NO_WEB) and "@" not in texto[
                max(0, texto.lower().find(dl) - 1):texto.lower().find(dl)]:
            res["sitio_web"] = "https://" + dl.removeprefix("www.")
            break
    return res


def es_negocio(termino, texto):
    import alojamientos
    t = alojamientos._norm(texto)
    claves = [w for w in alojamientos._norm(termino).split() if len(w) >= 4]
    return any(w in t for w in claves) or bool(PALABRAS_NEGOCIO.search(texto))


async def fase1(cfg, cliente, nichos, ciudades, redes):
    target = int(cfg["busqueda"].get("target_por_nicho", 50))
    por_nicho = {}
    for canonico, terminos in nichos:
        items, vistos = [], set()
        for ciudad in ciudades:
            c = ciudad.split(",")[0].strip()
            for red in redes:
                for termino in terminos[:2]:
                    if motor.PARAR.is_set() or len(items) >= target:
                        break
                    consulta = f'site:{REDES[red]} {termino} {c}'
                    for url, titulo, snippet in await busqueda_web.resultados(
                            cliente, consulta, detalle=True):
                        if REDES[red] not in url:
                            continue
                        usuario = perfil_de(url, red)
                        if not usuario or (red, usuario.lower()) in vistos:
                            continue
                        texto = f"{titulo} {snippet}"
                        if not es_negocio(termino, texto):
                            continue
                        vistos.add((red, usuario.lower()))
                        items.append({"red": red, "usuario": usuario, "url": url,
                                      "titulo": titulo, "snippet": snippet,
                                      "ciudad": ciudad})
        log.info(f"  [{canonico}] {len(items)} perfiles de negocio en redes")
        por_nicho[canonico] = items[:target]
    return por_nicho


async def worker(page, cola, escritor, lock, cliente, cfg, vistos):
    import alojamientos
    ex = cfg["extraccion"]
    usar_maps = ex.get("buscar_en_maps", True)
    usar_web = ex.get("busqueda_web", True)
    while not motor.PARAR.is_set():
        try:
            canonico, it = cola.get_nowait()
        except asyncio.QueueEmpty:
            return
        try:
            ciudad = it["ciudad"]
            pais = telefonos.pais_de_texto(ciudad) or None
            nombre = nombre_de_titulo(it["titulo"], it["usuario"])
            url_perfil = (f"https://www.instagram.com/{it['usuario']}" if it["red"] == "instagram"
                          else f"https://www.facebook.com/{it['usuario']}")
            clave = f"{alojamientos._norm(nombre)}|{alojamientos._norm(ciudad)}"
            async with lock:
                if clave in vistos or escritor.ya_existe(url_perfil):
                    continue
                vistos.add(clave)

            datos = alojamientos.fila_vacia()
            datos.update(contactos_de_texto(f"{it['titulo']} {it['snippet']}", pais))
            datos.update(nombre=nombre, categoria=canonico, zona=ciudad,
                         fuente=it["red"].capitalize(), url_fuente=url_perfil,
                         url_maps=url_perfil)
            datos[it["red"]] = f"{REDES[it['red']]}/{it['usuario']}"
            origen = [it["red"].capitalize()]

            if usar_maps and not (datos["telefono"] or datos["whatsapp"]):
                if await alojamientos._contactos_desde_maps(page, cfg, datos, nombre,
                                                            ciudad, canonico):
                    origen.append("Google Maps")
                    datos["url_maps"] = datos.get("url_maps") or url_perfil
            if usar_web and not datos["sitio_web"]:
                w = await busqueda_web.buscar(cliente, nombre, ciudad)
                if w.get("sitio_web"):
                    datos["sitio_web"] = w["sitio_web"]
                    origen.append("Búsqueda web")
                for k in ("instagram", "facebook"):
                    if w.get(k) and not datos.get(k):
                        datos[k] = w[k]
            if datos["sitio_web"]:
                cont = await motor.extraer_contactos(
                    cliente, datos["sitio_web"], ex.get("timeout_web_seg", 10),
                    ex.get("extraer_redes", True), decisor=ex.get("buscar_decisor", False))
                for k, v in cont.items():
                    if v and not datos.get(k):
                        datos[k] = v
            datos["sin_web"] = "" if datos["sitio_web"] else "SÍ"
            datos["origen_contacto"] = " + ".join(origen)
            verificacion.enriquecer(datos)
            await auditoria_web.postproceso(datos, cliente, cfg)
            datos["contactar_via"] = ("WhatsApp" if datos["whatsapp"] else
                                      "Teléfono" if datos["telefono"] else
                                      "Email" if datos["email"] else
                                      f"Mensaje directo en {it['red'].capitalize()}")
            async with lock:
                escritor.escribir(canonico, datos)
                k, total = escritor.conteo[canonico], escritor.total
                motor.PROGRESO["total"] = total
            if motor.ON_LEAD:
                try:
                    motor.ON_LEAD(dict(datos, _nicho=canonico))
                except Exception:
                    pass
            log.info(f"  [{canonico}] {k}. {nombre} ({it['red']}, contacto: "
                     f"{datos['contactar_via']}, score {datos['score']})")
            await asyncio.sleep(0.3 + random.random() * 0.4)
        finally:
            cola.task_done()


async def ejecutar(cfg, paginas, escritor, cliente, nichos):
    b = cfg["busqueda"]
    ciudades = [c.strip() for c in b.get("ciudades", []) if str(c).strip()]
    redes = [r for r in (b.get("redes") or ["instagram", "facebook"]) if r in REDES]
    if not nichos or not ciudades:
        log.error("Agrega al menos un nicho y una ciudad.")
        return
    if cfg["rendimiento"].get("modo_prueba"):
        ciudades, redes = ciudades[:1], redes[:1]
    propio = None
    if cliente is None:
        import httpx
        cliente = propio = httpx.AsyncClient(headers={"User-Agent": motor.USER_AGENT},
                                             verify=False)
    try:
        log.info(f"=== FASE 1: perfiles en {', '.join(redes)} · {len(nichos)} nichos × "
                 f"{len(ciudades)} ciudades ===")
        por_nicho = await fase1(cfg, cliente, nichos, ciudades, redes)
        if motor.PARAR.is_set():
            return
        cola = asyncio.Queue()
        for canonico, items in por_nicho.items():
            for it in items:
                cola.put_nowait((canonico, it))
        if cola.empty():
            log.warning("No se encontraron perfiles de negocio. Prueba otros nichos o "
                        "ciudades (el buscador web también puede estar en pausa).")
            return
        log.info("=== FASE 2: contactos de cada perfil ===")
        lock, vistos = asyncio.Lock(), set()
        res = await asyncio.gather(*[worker(pg, cola, escritor, lock, cliente, cfg, vistos)
                                     for pg in paginas], return_exceptions=True)
        for r in res:
            if isinstance(r, Exception):
                log.warning(f"Aviso en redes: {r}")
    finally:
        if propio:
            await propio.aclose()
