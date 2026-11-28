"""
============================================================
 FUENTE · Directorios de empresas  (Páginas Amarillas, Cylex…)
============================================================
Busca negocios en portales de directorio de cada país, además de
Google Maps. Útil para encontrar empresas que NO aparecen bien en Maps
(o que tienen ficha en el directorio pero no web propia: clientes ideales
para quien vende servicios web).

Cómo funciona (no depende del diseño de cada portal):
  FASE 1  Para cada nicho × ciudad × portal se busca en la web
          '<nicho> <ciudad> site:<portal>' y se juntan las páginas del portal.
  FASE 2  Cada página se descarga y se leen los datos estructurados
          (JSON-LD de schema.org: LocalBusiness / Organization), que casi
          todos los directorios publican para Google. Si no hay, se toma el
          título, el teléfono (enlaces tel:), el correo y la web.
          Luego: Maps (si falta teléfono), búsqueda web (si falta web),
          contactos desde la web, verificación, auditoría y score.

Los portales se editan en la app (uno por línea). Los de cada país vienen
precargados.
"""
import re
import json
import html as htmlmod
import random
import asyncio
import urllib.parse

import scraper_google_maps as motor
import verificacion
import busqueda_web
import auditoria_web

log = motor.log

PORTALES_PAIS = {
    "Colombia": ["paginasamarillas.com.co"],
    "Panamá": ["paginasamarillas.com.pa"],
    "República Dominicana": ["paginasamarillas.com.do"],
    "España": ["paginasamarillas.es", "cylex-espana.es"],
    "Venezuela": ["cylex.com.ve", "guiavenezuela.com.ve"],
}
MARCAS_PORTAL = ("páginas amarillas", "paginas amarillas", "publicar", "cylex",
                 "guía venezuela", "guia venezuela", "infoguia")
SOCIALES = ("facebook.com", "instagram.com", "twitter.com", "x.com", "linkedin.com",
            "youtube.com", "tiktok.com", "wa.me", "whatsapp.com", "pinterest.")
TIPOS_NEGOCIO = re.compile(r"business|organization|store|restaurant|clinic|dentist|"
                           r"hotel|lodging|office|service|agency|shop|center|physician|"
                           r"attorney|realestate|veterinary|beauty|health|school|place",
                           re.I)


def _dominio(url):
    return urllib.parse.urlparse(url).netloc.lower().removeprefix("www.")


def _texto(v):
    if isinstance(v, dict):
        return v.get("name") or v.get("@id") or ""
    if isinstance(v, list):
        return ", ".join(_texto(x) for x in v if x)
    return str(v or "")


def _direccion(adr):
    if isinstance(adr, dict):
        partes = [adr.get(k) for k in ("streetAddress", "addressLocality",
                                       "addressRegion", "addressCountry")]
        return ", ".join(_texto(p) for p in partes if p)
    return _texto(adr)


def negocios_jsonld(pagina_html, portal):
    """Extrae negocios de los bloques JSON-LD de una página del directorio."""
    salida = []
    for bloque in re.findall(r'<script[^>]+application/ld\+json[^>]*>(.*?)</script>',
                             pagina_html, re.S | re.I):
        try:
            data = json.loads(htmlmod.unescape(bloque.strip()))
        except Exception:
            continue
        pila = data if isinstance(data, list) else [data]
        while pila:
            o = pila.pop()
            if isinstance(o, list):
                pila.extend(o)
                continue
            if not isinstance(o, dict):
                continue
            for k in ("@graph", "itemListElement", "item", "mainEntity"):
                if isinstance(o.get(k), (list, dict)):
                    pila.append(o[k])
            tipo = _texto(o.get("@type"))
            nombre = _texto(o.get("name")).strip()
            tel = _texto(o.get("telephone"))
            if not nombre or not TIPOS_NEGOCIO.search(tipo or ""):
                continue
            if any(m in nombre.lower() for m in MARCAS_PORTAL):
                continue   # es el propio portal, no un negocio
            if not (tel or o.get("address") or o.get("email")):
                continue
            web, ig, fb = "", "", ""
            enlaces = [o.get("url")] + (o.get("sameAs") if isinstance(o.get("sameAs"), list)
                                         else [o.get("sameAs")])
            for u in enlaces:
                u = _texto(u)
                if not u.startswith("http"):
                    continue
                d = _dominio(u)
                if portal in d:
                    continue
                if "instagram.com" in d:
                    ig = ig or "instagram.com/" + motor._limpiar_ig(urllib.parse.urlparse(u).path)
                elif "facebook.com" in d:
                    fb = fb or "facebook.com/" + motor._limpiar_fb(urllib.parse.urlparse(u).path)
                elif not any(s in d for s in SOCIALES):
                    web = web or u
            geo = o.get("geo") or {}
            salida.append({
                "nombre": htmlmod.unescape(nombre)[:120],
                "telefono": tel.split(",")[0].strip(),
                "email": _texto(o.get("email")).replace("mailto:", "").strip(),
                "sitio_web": web, "instagram": ig, "facebook": fb,
                "direccion": _direccion(o.get("address")),
                "coordenadas": (f"{geo.get('latitude')},{geo.get('longitude')}"
                                if isinstance(geo, dict) and geo.get("latitude") else ""),
                "categoria_portal": tipo,
            })
    return salida


def negocio_basico(pagina_html, portal):
    """Respaldo sin JSON-LD: título + primer teléfono/correo/web de la página."""
    h1 = re.search(r"<h1[^>]*>(.*?)</h1>", pagina_html, re.S | re.I)
    nombre = htmlmod.unescape(re.sub(r"<[^>]+>", " ", h1.group(1))).strip() if h1 else ""
    nombre = re.sub(r"\s+", " ", nombre)
    if not nombre or len(nombre) > 120 or any(m in nombre.lower() for m in MARCAS_PORTAL):
        return []
    tel = re.search(r'href=["\']tel:([+\d][\d\s\-().]{6,20})', pagina_html, re.I)
    mail = re.search(r'href=["\']mailto:([^"\'?]+@[^"\'?]+)', pagina_html, re.I)
    web = ""
    for u in re.findall(r'href=["\'](https?://[^"\']+)["\'][^>]*>[^<]{0,40}'
                        r'(?:sitio web|p[aá]gina web|website|visitar web|ir a la web)',
                        pagina_html, re.I):
        d = _dominio(u)
        if portal not in d and not any(s in d for s in SOCIALES):
            web = u
            break
    if not (tel or mail or web):
        return []
    return [{"nombre": nombre, "telefono": tel.group(1) if tel else "",
             "email": mail.group(1) if mail else "", "sitio_web": web,
             "instagram": "", "facebook": "", "direccion": "", "coordenadas": "",
             "categoria_portal": ""}]


async def descargar(cliente, page, url):
    """Primero HTTP simple; si el portal lo bloquea, con el navegador."""
    try:
        r = await cliente.get(url, timeout=15, follow_redirects=True)
        if r.status_code == 200 and len(r.text) > 2000:
            return r.text
    except Exception:
        pass
    try:
        await page.goto(url, wait_until="domcontentloaded")
        await page.wait_for_timeout(1800 + random.randint(0, 700))
        return await page.content()
    except Exception:
        return ""


def portales_de(b):
    lista = [p.strip().lower().removeprefix("https://").removeprefix("http://")
             .removeprefix("www.").strip("/")
             for p in b.get("portales", []) if p and p.strip()]
    return lista or sum(PORTALES_PAIS.values(), [])


# ------------------------------------------------------------
#  FASE 1: páginas del portal desde el buscador
# ------------------------------------------------------------
async def fase1(cfg, cliente, nichos, ciudades, portales):
    target = int(cfg["busqueda"].get("target_por_nicho", 50))
    paginas = {}
    for canonico, terminos in nichos:
        urls, vistos = [], set()
        for ciudad in ciudades:
            for portal in portales:
                if motor.PARAR.is_set() or len(urls) >= target:
                    break
                for termino in terminos[:2]:
                    consulta = f'{termino} {ciudad.split(",")[0]} site:{portal}'
                    for url, _ in await busqueda_web.resultados(cliente, consulta):
                        if portal in _dominio(url) and url not in vistos:
                            vistos.add(url)
                            urls.append((url, ciudad, portal))
                    if len(urls) >= target:
                        break
        log.info(f"  [{canonico}] {len(urls)} páginas de directorio encontradas")
        paginas[canonico] = urls[:target]
    return paginas


# ------------------------------------------------------------
#  FASE 2: negocios de cada página
# ------------------------------------------------------------
async def worker(page, cola, escritor, lock, cliente, cfg, vistos):
    import alojamientos
    ex = cfg["extraccion"]
    usar_maps = ex.get("buscar_en_maps", True)
    usar_web = ex.get("busqueda_web", True)
    timeout_web = ex.get("timeout_web_seg", 10)
    quiere_redes = ex.get("extraer_redes", True)
    while not motor.PARAR.is_set():
        try:
            canonico, url, ciudad, portal = cola.get_nowait()
        except asyncio.QueueEmpty:
            return
        try:
            pagina = await descargar(cliente, page, url)
            if not pagina:
                continue
            negocios = negocios_jsonld(pagina, portal) or negocio_basico(pagina, portal)
            for n in negocios:
                if motor.PARAR.is_set():
                    break
                clave = f"{alojamientos._norm(n['nombre'])}|{alojamientos._norm(ciudad)}"
                ident = f"{url}#{urllib.parse.quote(n['nombre'][:60])}"
                async with lock:
                    if clave in vistos or escritor.ya_existe(ident):
                        continue
                    vistos.add(clave)

                datos = alojamientos.fila_vacia()
                datos.update({k: v for k, v in n.items() if k in datos})
                datos["telefono"] = motor.normalizar_tel(datos["telefono"])
                # url_fuente lleva el nombre tras '#': identifica al negocio aunque
                # la página del directorio liste varios (y permite reanudar sin repetir)
                datos.update(fuente="Directorio", zona=ciudad, categoria=canonico,
                             url_fuente=ident, url_maps=ident)
                origen = [portal]

                if usar_maps and not datos["telefono"]:
                    if await alojamientos._contactos_desde_maps(
                            page, cfg, datos, n["nombre"], ciudad, canonico):
                        origen.append("Google Maps")
                if not datos.get("url_maps"):
                    datos["url_maps"] = ident
                if usar_web and not datos["sitio_web"]:
                    w = await busqueda_web.buscar(cliente, n["nombre"], ciudad)
                    if any(w.values()):
                        origen.append("Búsqueda web")
                    for k, v in w.items():
                        if v and not datos.get(k):
                            datos[k] = v
                if datos["sitio_web"]:
                    cont = await motor.extraer_contactos(
                        cliente, datos["sitio_web"], timeout_web, quiere_redes,
                        decisor=ex.get("buscar_decisor", False))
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
                                          "Redes" if (datos["instagram"] or datos["facebook"])
                                          else "Ficha del directorio")
                async with lock:
                    escritor.escribir(canonico, datos)
                    k, total = escritor.conteo[canonico], escritor.total
                    motor.PROGRESO["total"] = total
                if motor.ON_LEAD:
                    try:
                        motor.ON_LEAD(dict(datos, _nicho=canonico))
                    except Exception:
                        pass
                extra = (f", oportunidad {datos['oportunidad']}: {datos['servicio_sugerido']}"
                         if datos.get("servicio_sugerido") else "")
                log.info(f"  [{canonico}] {k}. {datos['nombre']} "
                         f"(score {datos['score']}{extra})")
        finally:
            cola.task_done()


async def ejecutar(cfg, paginas, escritor, cliente, nichos):
    b = cfg["busqueda"]
    ciudades = [c.strip() for c in b.get("ciudades", []) if str(c).strip()]
    portales = portales_de(b)
    if not nichos:
        log.error("Agrega al menos un nicho.")
        return
    if not ciudades:
        log.error("Agrega al menos una ciudad (ej: Bogotá, Colombia).")
        return
    if cfg["rendimiento"].get("modo_prueba"):
        ciudades, portales = ciudades[:1], portales[:1]
    propio = None
    if cliente is None:
        import httpx
        cliente = propio = httpx.AsyncClient(headers={"User-Agent": motor.USER_AGENT},
                                             verify=False)
    try:
        log.info(f"=== FASE 1: directorios ({', '.join(portales)}) · "
                 f"{len(nichos)} nichos × {len(ciudades)} ciudades ===")
        por_nicho = await fase1(cfg, cliente, nichos, ciudades, portales)
        if motor.PARAR.is_set():
            return
        log.info("=== FASE 2: negocios de cada página + contactos ===")
        cola = asyncio.Queue()
        for canonico, urls in por_nicho.items():
            for url, ciudad, portal in urls:
                cola.put_nowait((canonico, url, ciudad, portal))
        if cola.empty():
            log.warning("No se encontraron páginas en los directorios. Prueba con otros "
                        "nichos/ciudades o revisa la lista de portales.")
            return
        vistos = set()
        lock = asyncio.Lock()
        res = await asyncio.gather(*[worker(pg, cola, escritor, lock, cliente, cfg, vistos)
                                     for pg in paginas], return_exceptions=True)
        for r in res:
            if isinstance(r, Exception):
                log.warning(f"Aviso en directorios: {r}")
    finally:
        if propio:
            await propio.aclose()

