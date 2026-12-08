import json, pathlib
from playwright.sync_api import sync_playwright
A=str(pathlib.Path(__file__).resolve().parent.parent/'app'/'src'/'main'/'assets')+'/'
L=pathlib.Path(A+'olz_list.js').read_text(); P=pathlib.Path(A+'olz_place.js').read_text()
fails=0
def ok(c,m):
    global fails
    print(('PASS ' if c else 'FALLA ')+m); fails+= 0 if c else 1
feed_html='<div role="main"><div role="feed" style="height:200px;overflow:auto"><div style="height:2000px">'+''.join(f'<div><a class="hfpxzc" href="https://www.google.com/maps/place/Negocio+{i}/data=!4m7!3m6!1s0x1:0x{i}!8m2!3d4.4{i}!4d-75.2{i}">N{i}</a></div>' for i in range(5))+'</div></div></div>'
place_html='''<div role="main"><h1 class="DUwDvf lfPIob">Veterinaria Los Pinos</h1><div class="F7nice"><span>4,6</span><span>(1.234)</span></div>
<button class="DkEaL">Veterinario</button><button data-item-id="address" aria-label="Dirección: Cra. 5 #10-20, Ibagué, Tolima"></button>
<button data-item-id="phone:tel:+573001234567" aria-label="Teléfono: 300 1234567"></button><a data-item-id="authority" href="https://vetpinos.com/">vetpinos.com</a>
<div aria-label="Horario: lunes, 8 a.m. a 6 p.m."></div></div>'''
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page()
    def route(r):
        u=r.request.url
        if 'vacio' in u: r.fulfill(body='<html><body><div role="main">Google Maps no encuentra veterinaria xyz</div></body></html>', content_type='text/html; charset=utf-8')
        elif '/maps/search/' in u: r.fulfill(body='<html><body>'+feed_html+'</body></html>', content_type='text/html; charset=utf-8')
        elif '/maps/place/Cerrado' in u: r.fulfill(body='<html><body><div role="main"><h1 class="DUwDvf">Cerrado SA</h1><span>Cerrado permanentemente</span></div></body></html>', content_type='text/html; charset=utf-8')
        elif '/maps/place/Insta' in u: r.fulfill(body='<html><body><div role="main"><h1 class="DUwDvf">Insta</h1><a data-item-id="authority" href="https://www.instagram.com/insta.co/">ig</a></div></body></html>', content_type='text/html; charset=utf-8')
        elif '/maps/place/' in u: r.fulfill(body='<html><body>'+place_html+'</body></html>', content_type='text/html; charset=utf-8')
        elif '/sorry/' in u: r.fulfill(body='<html><body><form id="captcha-form"></form></body></html>', content_type='text/html; charset=utf-8')
        elif 'vacio' in u: r.fulfill(body='<html><body><div role="main">Google Maps no encuentra veterinaria xyz</div></body></html>', content_type='text/html; charset=utf-8')
        else: r.fulfill(body='<html></html>', content_type='text/html; charset=utf-8')
    pg.route('**/*', route)
    pg.goto('https://www.google.com/maps/search/veterinaria+Ibagu%C3%A9/@4.43,-75.23,15z?hl=es')
    r=json.loads(pg.evaluate(L))
    ok(r['feed'] and len(r['links'])==5 and not r['end'], 'lista: 5 enlaces '+str(len(r['links'])))
    ok(pg.evaluate("document.querySelector('div[role=feed]').scrollTop")>0, 'baja la lista')
    pg.evaluate("document.querySelector('div[role=feed]').insertAdjacentHTML('beforeend','<span>Llegaste al final de la lista.</span>')")
    ok(json.loads(pg.evaluate(L))['end'], 'detecta fin de la lista')
    pg.goto('https://www.google.com/maps/place/Veterinaria+Los+Pinos/data=!4m7!3m6!1s0x1:0x2!8m2!3d4.4401!4d-75.2302!16s?hl=es')
    r=json.loads(pg.evaluate(L)); ok(r['single'] and not r['feed'], 'resultado único directo')
    d=json.loads(pg.evaluate(P))
    ok(d['nombre']=='Veterinaria Los Pinos' and d['calificacion']=='4.6' and d['resenas']=='1234', 'ficha: nombre, 4.6, 1234 reseñas '+json.dumps(d,ensure_ascii=False))
    ok(d['direccion'].startswith('Cra. 5') and d['telefono']=='300 1234567' and d['sitio_web']=='https://vetpinos.com/' and d['categoria']=='Veterinario', 'ficha: dirección, teléfono, web, categoría')
    ok(d['coordenadas']=='4.4401,-75.2302' and d['horario'].startswith('lunes') and not d['cerrado'], 'ficha: coordenadas del lugar y horario')
    pg.goto('https://www.google.com/maps/place/Cerrado'); ok(json.loads(pg.evaluate(P))['cerrado'], 'detecta cerrado permanentemente')
    pg.goto('https://www.google.com/maps/place/Insta'); d=json.loads(pg.evaluate(P)); ok(d['instagram'] and d['sitio_web']=='', 'Instagram no cuenta como web')
    pg.goto('https://www.google.com/sorry/index'); ok(json.loads(pg.evaluate(L))['blocked'] and json.loads(pg.evaluate(P))['blocked'], 'captcha detectado')
    pg.goto('https://www.google.com/maps/search/vacio'); ok(json.loads(pg.evaluate(L))['none'], 'sin resultados')
    b.close()
print('fallas', fails)
S=pathlib.Path(A+'olz_search.js').read_text()
serp='''<div id="search"><div id="rso"><div class="MjjYud"><div class="g"><a href="https://www.facebook.com/vetpinos"><h3>Veterinaria Los Pinos - Facebook</h3></a><div class="VwiC3b">Veterinaria Los Pinos, Ibagué. Escríbenos a vetpinos@gmail.com o al 300 123</div></div></div>
<div class="MjjYud"><div class="g"><a href="https://www.paginasamarillas.com.co/x"><h3>Los Pinos | Páginas Amarillas</h3></a><div class="VwiC3b">Dirección Cra 5</div></div></div>
<div class="MjjYud"><div class="g"><a href="https://www.google.com/maps/place/x"><h3>Maps</h3></a></div></div></div></div>
<div id="rhs"><a href="https://vetpinos.com/">Sitio web</a></div>'''
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page()
    pg.route('**/*', lambda r: r.fulfill(body='<html><body>'+(serp if 'q=' in r.request.url else '<p>No se han encontrado resultados para tu búsqueda</p>')+'</body></html>', content_type='text/html; charset=utf-8'))
    pg.goto('https://www.google.com/search?q=%22Veterinaria%22&hl=es')
    d=json.loads(pg.evaluate(S))
    ok(d['ready'] and len(d['organic'])==2, 'google: 2 resultados (sin enlaces de Google) '+str(len(d['organic'])))
    ok('vetpinos@gmail.com' in d['organic'][0]['snippet'] and d['organic'][0]['title'].startswith('Veterinaria Los Pinos'), 'google: título y fragmento con correo')
    ok(d['kg_website']=='https://vetpinos.com/', 'google: sitio web del panel derecho')
    pg.goto('https://www.google.com/search?x=1'); d=json.loads(pg.evaluate(S)); ok(d['ready'] and not d['organic'], 'google: sin resultados')
    b.close()
print('fallas', fails)
raise SystemExit(1 if fails else 0)
