"""
============================================================
 PROBAR FUENTE  (botón "🔍 Probar fuente" en la app)
============================================================
Corre una prueba corta contra el sitio real y escribe en el Registro qué
datos logra leer y cuáles no. No guarda leads.

  Booking / Airbnb : busca el primer destino, abre 2 fichas y muestra
                     cada campo (✓ encontrado / ✗ vacío).
  Directorios      : busca el primer nicho en la primera ciudad en cada
                     portal y muestra cuántos negocios lee por página.

Las capturas de pantalla quedan en la carpeta  debug/  de los datos de
la app, para enviarlas si algo falla.
"""
import os
import time

import scraper_google_maps as motor

log = motor.log

CAMPOS_ALOJ = ["nombre", "tipo_alojamiento", "direccion", "coordenadas", "estrellas",
               "calificacion_fuente", "resenas", "mascotas", "gestor", "anfitrion",
               "anuncios_anfitrion", "telefono"]


async def _captura(page, nombre):
    try:
        dbg = os.path.join(motor.dir_datos(), "debug")
        os.makedirs(dbg, exist_ok=True)
        ruta = os.path.join(dbg, f"{nombre}_{int(time.time())}.png")
        await page.screenshot(path=ruta)
        return ruta
    except Exception:
        return ""


async def _alojamientos(cfg, page, fuente):
    import alojamientos
    import auditoria_web
    nombre_f, mod = alojamientos.FUENTES[fuente]
    destinos = [d for d in cfg["busqueda"].get("destinos", []) if d.strip()]
    if not destinos:
        log.error("Escribe al menos un destino para probar.")
        return
    destino = destinos[0]
    log.info(f"🔍 Probando {nombre_f} con '{destino}'…")
    items = await mod.recolectar(page, destino, 3, cfg["busqueda"].get("solo_mascotas", True))
    cap = await _captura(page, f"prueba_{fuente}_busqueda")
    if not items:
        bloqueo = await alojamientos.bloqueo_plataforma(page)
        log.warning(f"✗ Búsqueda: 0 resultados"
                    f"{' — el sitio mostró una verificación anti-robots' if bloqueo else ''}.")
        log.warning(f"   URL: {page.url}")
        log.warning(f"   Captura: {cap}")
        return
    log.info(f"✓ Búsqueda: {len(items)} fichas encontradas (ej: {items[0]['url']})")
    for it in items[:2]:
        ficha = await mod.extraer(page, it["url"])
        cap = await _captura(page, f"prueba_{fuente}_ficha")
        if not ficha:
            log.warning(f"✗ No se pudo leer la ficha {it['url']} (captura: {cap})")
            continue
        log.info(f"— Ficha: {it['url']}")
        for c in CAMPOS_ALOJ:
            if c in ficha or c in ("nombre", "mascotas"):
                v = str(ficha.get(c) or "")
                log.info(f"   {'✓' if v else '✗'} {c}: {v[:80] if v else '(vacío)'}")
        pm = auditoria_web.puntaje_mascotas(f"{ficha.get('mascotas', '')} {ficha.get('_texto', '')}")
        log.info(f"   ✓ puntaje_mascotas: {pm}/10")
    log.info("Si un campo importante sale ✗ en todas las fichas, envía las capturas de "
             "la carpeta debug para ajustar el selector.")


async def _directorios(cfg, page, cliente, nichos):
    import scraper_directorios as sd
    import busqueda_web
    ciudades = [c for c in cfg["busqueda"].get("ciudades", []) if c.strip()]
    if not nichos or not ciudades:
        log.error("Escribe al menos un nicho y una ciudad para probar.")
        return
    canonico, terminos = nichos[0]
    ciudad = ciudades[0]
    for portal in sd.portales_de(cfg["busqueda"]):
        consulta = f'{terminos[0]} {ciudad.split(",")[0]} site:{portal}'
        res = [u for u, _ in await busqueda_web.resultados(cliente, consulta)
               if portal in sd._dominio(u)]
        if not res:
            log.warning(f"✗ {portal}: el buscador no devolvió páginas para «{consulta}»")
            continue
        log.info(f"✓ {portal}: {len(res)} páginas (ej: {res[0]})")
        pagina = await sd.descargar(cliente, page, res[0])
        ld = sd.negocios_jsonld(pagina, portal)
        basico = [] if ld else sd.negocio_basico(pagina, portal)
        negocios = ld or basico
        metodo = "datos estructurados" if ld else ("título/enlaces" if basico else "—")
        log.info(f"   {'✓' if negocios else '✗'} {len(negocios)} negocio(s) leídos ({metodo})")
        for n in negocios[:3]:
            log.info(f"     · {n['nombre']} | tel {n['telefono'] or '✗'} | "
                     f"web {n['sitio_web'] or '✗'} | email {n['email'] or '✗'}")
        if not negocios:
            await page.goto(res[0], wait_until="domcontentloaded")
            log.warning(f"   Captura: {await _captura(page, 'prueba_directorio')}")


async def _redes(cfg, cliente, nichos):
    import scraper_redes as sr
    import telefonos
    b = cfg["busqueda"]
    ciudades = [c for c in b.get("ciudades", []) if c.strip()]
    if not nichos or not ciudades:
        log.error("Escribe al menos un nicho y una ciudad para probar.")
        return
    prueba = dict(cfg, busqueda=dict(b, target_por_nicho=8))
    for red in (b.get("redes") or ["instagram", "facebook"]):
        por_nicho = await sr.fase1(prueba, cliente, nichos[:1], ciudades[:1], [red])
        items = next(iter(por_nicho.values()), [])
        log.info(f"{'✓' if items else '✗'} {red}: {len(items)} perfiles de negocio")
        pais = telefonos.pais_de_texto(ciudades[0]) or None
        for it in items[:4]:
            c = sr.contactos_de_texto(f"{it['titulo']} {it['snippet']}", pais)
            log.info(f"   · {sr.nombre_de_titulo(it['titulo'], it['usuario'])} "
                     f"(@{it['usuario']}) | wa {c['whatsapp'] or '✗'} | tel "
                     f"{c['telefono'] or '✗'} | email {c['email'] or '✗'}")


async def ejecutar(cfg, page, cliente, nichos):
    fuente = cfg["busqueda"].get("fuente", "google_maps")
    log.info("=" * 50)
    if fuente in ("booking", "airbnb"):
        await _alojamientos(cfg, page, fuente)
    elif fuente == "directorios":
        await _directorios(cfg, page, cliente, nichos)
    elif fuente == "redes":
        await _redes(cfg, cliente, nichos)
    else:
        log.info("Para Google Maps usa el 🧪 Modo prueba (1 nicho, 1 zona, 8 leads).")
    log.info("=" * 50)
    log.info("🔍 Prueba terminada (no se guardaron leads).")
