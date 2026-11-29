"""
Capturas de la web de un prospecto (escritorio y celular) para el informe PDF.
Usa el mismo navegador Chromium que instala la app.
"""
import asyncio


async def capturar(url, browser=None, timeout_ms=20000):
    """Devuelve (png_escritorio, png_celular) — bytes o None si no se pudo."""
    if not url:
        return None, None
    if not url.startswith("http"):
        url = "https://" + url
    propio = None
    try:
        if browser is None:
            from playwright.async_api import async_playwright
            propio = await async_playwright().start()
            browser = await propio.chromium.launch(headless=True)
        escritorio = celular = None
        for movil in (False, True):
            ctx = await browser.new_context(
                viewport={"width": 390, "height": 844} if movil else {"width": 1280, "height": 800},
                device_scale_factor=2 if movil else 1, is_mobile=movil, has_touch=movil,
                user_agent=("Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) "
                            "AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 "
                            "Safari/604.1") if movil else None,
                ignore_https_errors=True)
            page = await ctx.new_page()
            try:
                await page.goto(url, wait_until="domcontentloaded", timeout=timeout_ms)
                await page.wait_for_timeout(2500)
                png = await page.screenshot(type="png")
                if movil:
                    celular = png
                else:
                    escritorio = png
            except Exception:
                pass
            finally:
                await ctx.close()
        return escritorio, celular
    except Exception:
        return None, None
    finally:
        if propio:
            try:
                await browser.close()
            except Exception:
                pass
            await propio.stop()


if __name__ == "__main__":
    import sys
    e, c = asyncio.run(capturar(sys.argv[1]))
    print(bool(e), bool(c))
