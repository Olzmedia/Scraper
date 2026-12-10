# Lead Scraper · Google Maps

Aplicación de escritorio con **dashboard moderno** que extrae leads de negocios
desde Google Maps, los **verifica** y los muestra en una tabla interactiva
priorizada por calidad. Se compila a un `.exe` para Windows.

No usa la API de Google Places.

![interfaz: dashboard oscuro con panel de configuración, KPIs y tabla de leads]

---

## Qué hace

Por cada negocio obtiene y **verifica**: nombre, categoría, teléfono (+57),
**WhatsApp** (validado), email (**con verificación MX**), Instagram, Facebook,
sitio web (marca si está **activo o caído**), estado de **actividad** del
negocio (según reseñas), calificación, dirección, horario y coordenadas.

Cada lead recibe un **score** y la tabla queda ordenada del mejor al peor.

Funciones de captación:
- **Sinónimos por nicho** (`gimnasios | gym | crossfit`) para captar más.
- **WhatsApp e Instagram/Facebook** además de email.
- **Cuadrícula automática** (centro + radio) para cobertura sistemática.
- **Verificación de contactos** (email con registro MX, WhatsApp con formato).
- **Dashboard en vivo**: KPIs, tabla con filtros (por nicho, con WhatsApp,
  email válido, sin web, pendientes), marcar contactados, exportar a Excel.

---

## Archivos del proyecto

| Archivo | Para qué sirve |
|---------|----------------|
| `app_web.py` | La aplicación (dashboard) — **entrada principal** |
| `AUDITORIA.md` | Auditoría de cierre v6.0.0: hallazgos, correcciones y pruebas |
| `web/index.html` | La interfaz visual (HTML/CSS/JS) |
| `scraper_google_maps.py` | Motor de scraping |
| `alojamientos.py`, `scraper_booking.py`, `scraper_airbnb.py`, `busqueda_web.py` | Fuentes Booking / Airbnb + contactos vía Maps |
| `verificacion.py` | Verificación y enriquecimiento de leads |
| `version.py` | Número de versión (una sola fuente) |
| `LeadScraper.spec` | Receta de compilación PyInstaller |
| `.github/workflows/build.yml` | Compila el `.exe` en GitHub |
| `config.yaml` | Config para uso por consola (opcional) |
| `requirements.txt`, `icono.ico`, `icono.png`, `.gitignore` | Apoyo |

---

## Opción A — Compilar el `.exe` en GitHub (recomendado)

1. Crea un repositorio y sube **todos** los archivos (respeta la carpeta
   `.github/workflows/` y la carpeta `web/`).
2. Pestaña **Actions** → *Compilar EXE* → **Run workflow**.
   (O sube un tag `v2.0.0` para crear además un *Release* con el `.exe`.)
3. Descarga el `.exe` desde **Actions → Artifacts** (o **Releases**).

El navegador Chromium **se descarga solo la primera vez** desde la app, así que
el `.exe` queda liviano.

## Opción B — Compilar en tu PC (Windows)

```bash
pip install -r requirements.txt
pip install pyinstaller
pyinstaller LeadScraper.spec
```
El ejecutable queda en `dist/LeadScraper.exe`.

## Opción C — Correr sin compilar (desarrollo)

```bash
pip install -r requirements.txt
playwright install chromium
python app_web.py
```

---

## Uso de la app

1. Ábrela. La primera vez pulsa **Instalar navegador** (descarga ~150 MB, una vez).
2. Escribe **nichos** (sinónimos con `|`) y **zonas** (o activa la cuadrícula).
3. Pulsa **Iniciar**. Verás los leads aparecer en la tabla en tiempo real,
   con sus KPIs. Filtra, ordena por score y marca los que ya contactaste.
4. **Exportar Excel** genera el archivo con Dashboard y hoja por nicho.

---

## Notas técnicas

- **Windows 10/11** traen el runtime *WebView2* que usa la interfaz. En equipos
  muy antiguos podría pedir instalarlo (Microsoft lo ofrece gratis).
- Empieza con **concurrencia 2**. Si aparece captcha, el scraper **pausa** para
  que lo resuelvas; si te cortan, al reiniciar **retoma** donde iba.
- La verificación MX usa `dnspython`; si falta, degrada a una comprobación básica.

---

## Fuentes de alojamiento: Booking y Airbnb (pet-friendly)

En **Configuración → Fuente** elige *Booking* o *Airbnb*, escribe los
**destinos** (uno por línea, ej. `Santo Domingo, República Dominicana`) y pulsa
**Iniciar**. Está pensado para armar la lista de alojamientos que aceptan
mascotas y **contactar a los dueños para pedirles permiso** antes de
publicarlos como aliados.

Cómo consigue los contactos (Booking y Airbnb no los publican):

1. **Booking / Airbnb** → lista de alojamientos con el filtro de mascotas,
   tipo, política de mascotas, estrellas, calificación y coordenadas.
2. **Google Maps** → busca el mismo negocio (por nombre + ubicación) y toma
   teléfono, WhatsApp y web. Solo acepta la ficha si el nombre coincide.
3. **Gestor (Booking)** → si la ficha dice "Gestionado por …" o trae el
   nombre de la empresa, y el alojamiento no aparece en Maps, se busca la
   empresa gestora (útil para apartamentos de administradoras).
4. **Búsqueda web de respaldo** → si sigue sin web, busca el nombre en la web
   (DuckDuckGo) y toma el **sitio oficial**, **Instagram** y **Facebook**.
   Descarta portales y agencias (Booking, Expedia, TripAdvisor, blogs…): solo
   acepta un sitio si el dominio coincide con el nombre o es su portada.
   Si el buscador bloquea, se pausa 10 min y lo demás sigue.
5. **Web del negocio** → email, WhatsApp y teléfono (enlaces `tel:`), con la
   verificación de siempre.

La columna **Origen contacto** dice de dónde salió cada dato
(ej. `Google Maps (gestor)`, `Búsqueda web + Web del negocio`).

Privacidad en Airbnb: solo se buscan contactos de anfitriones que son
empresas o administradores: tienen ≥ N anuncios (configurable, por defecto 3;
si la ficha no lo dice, se cuentan en su perfil) o su nombre es de empresa
("Caribe Stays", "… Rentals", "… SRL"). En el Registro cada anuncio dice por
qué se buscó o no su contacto. Con nombres de una sola palabra ("Juan") solo
se acepta una ficha de Maps casi idéntica, para no confundirlo con otro negocio.
A los particulares no se les buscan datos personales: quedan con el botón
**Ver en Airbnb**. Varios anuncios del mismo anfitrión se agrupan en un lead.

Columnas nuevas: Fuente, Contactar vía, Política mascotas, Tipo alojamiento,
Estrellas, Calificación fuente, Anuncio, Anfitrión, Superanfitrión,
Anuncios anfitrión, Perfil anfitrión, Coincidencia Maps, URL fuente, Gestor,
Origen contacto.
Los CSV de versiones anteriores se actualizan solos al seguir escribiendo.

Teléfonos: además de Colombia (+57) se normalizan números de República
Dominicana (+1 809 / 829 / 849) y se validan para WhatsApp.

Archivos nuevos: `alojamientos.py` (orquestación + cruce con Maps),
`scraper_booking.py`, `scraper_airbnb.py`, `busqueda_web.py`.

**Si deja de encontrar resultados**: Booking y Airbnb cambian su HTML.
Revisa las capturas en `<datos>/debug/` y ajusta los selectores al inicio
de `scraper_booking.py` / `scraper_airbnb.py`. Usa **concurrencia 1** o el
modo prudente: estos sitios bloquean más rápido que Google Maps.

---

## Objetivo: clientes para tus servicios o aliados pet-friendly (v5.5)

Arriba en Configuración elige el **Objetivo**. Cambia cómo se ordenan los
leads (score) y qué datos extra se calculan.

**Mis datos** (Ajustes): cada persona que use el programa escribe su nombre,
empresa, web, teléfono y qué hace su empresa. Las plantillas los insertan
solos con {mi_nombre}, {mi_empresa}, {mi_web}, {mi_telefono} y
{mi_descripcion}. Si falta alguno, el mensaje muestra [tu nombre] para que
se note antes de enviarlo.

### Clientes para tus servicios — auditoría web
Con *Auditar webs* activo, cada negocio recibe:
- **Oportunidad (0-10)**: cuánto necesita tus servicios.
- **Servicio sugerido**: Página web nueva, Rediseño web, Tienda virtual,
  Optimización y hosting, Chatbot IA / WhatsApp, SEO y analítica,
  Automatización con IA.
- **Problemas web**: sin web, web caída, sin HTTPS, no adaptada a móvil,
  lenta, © antiguo, constructor gratuito (Wix, Webnode…), comercio sin
  tienda online, sin WhatsApp/chat, sin analítica, SEO básico incompleto.
Filtro **Oportunidad alta** = 6 o más.

### Fuente: Directorios de empresas
Busca tus nichos en portales como Páginas Amarillas (Colombia, Panamá, RD,
España) y Cylex (España, Venezuela). Botón **País** carga ciudades y
portales; puedes agregar otros portales (uno por línea). Lee los datos
estructurados que publican los portales; si falta el teléfono lo busca en
Maps y si falta la web, en internet.

### Aliados pet-friendly — puntaje de mascotas
`Puntaje mascotas` (0-10): admite mascotas, sin cargo extra, perros grandes,
jardín/zona verde, playa. Destinos predefinidos de República Dominicana y
plantilla de nichos "Lugares pet-friendly (aliados)".

### 🔍 Probar fuente
En Booking, Airbnb y Directorios: hace una prueba corta contra el sitio
real y muestra en el Registro qué campos lee (✓) y cuáles no (✗), con
capturas en `debug/`. No guarda leads.

### Seguimiento por etapas
Columna **Etapa**: Por contactar → Contactado → Seguimiento enviado →
Respondió → Aceptó (permiso) → Publicado / Rechazó.
- Al abrir WhatsApp o Correo desde la tabla, pasa solo a *Contactado*.
- **🔔 Toca insistir**: contactados hace N días (Ajustes) sin respuesta. El
  botón de contacto usa entonces el **segundo mensaje**.
- **Aceptó** abre un cuadro para registrar el permiso (fecha, canal, quién
  autorizó, nota): tu respaldo legal para publicarlo.
- El Excel exportado trae una hoja **Seguimiento** con todo esto.

### Mensajes personalizados
Ajustes → *Plantillas listas*: invitar a un lugar pet-friendly u ofrecer tus
servicios según su web (con segundo mensaje y
línea para darse de baja). Variables: {nombre}, {zona}, {detalle} (frase
concreta: su política de mascotas o lo que le falta a su web), {servicio},
{problema_web}, {mascotas}, {web}.

Zonas predefinidas de Google Maps: República Dominicana, Colombia, Panamá,
Venezuela y España.

---

## Más leads y contactos (v5.6)

**Teléfonos de 5 países.** Colombia (+57), República Dominicana (+1 809/829/849),
Panamá (+507), España (+34) y Venezuela (+58). El país se toma del prefijo, de
la zona/ciudad del lead o de la búsqueda. Un **celular** sin enlace de WhatsApp
se usa como WhatsApp con estado `celular (probable)`.

**Más allá del tope de Maps.** Maps muestra ~120 resultados por búsqueda. Si
una zona llega al tope sin terminar la lista (y aún faltan leads para la meta
de *Leads/nicho*), se divide sola en 4 zonas con más zoom (hasta 2 niveles).
Para aprovecharlo pon una meta mayor a 100.

**Fuente: Instagram / Facebook.** Encuentra negocios que venden por redes
(muchos sin web) buscando `site:instagram.com <nicho> <ciudad>` y lee el
WhatsApp, teléfono, correo o web de su descripción. Solo perfiles que parecen
de negocio; descarta publicaciones y perfiles personales de Facebook. No inicia
sesión en las redes.

**Quién decide.** *Buscar al que decide* revisa Nosotros / Equipo / Contacto de
la web y guarda nombre y cargo (gerente, director/a, dueño/a, fundador/a, CEO…)
y el **correo con nombre** (laura@) por encima de los genéricos (info@). El
botón Correo usa ese correo y {saludo} saluda por el nombre de pila.

**⚡ Señales de buen momento** (columna *Señales*, filtro *Buen momento*):
recién inaugurado en Maps, pocas o ninguna reseña, anuncio de apertura o nueva
sede en su web, busca personal de marketing (en su web o, con *Buscar vacantes
de marketing*, en portales de empleo como Computrabajo, elempleo o InfoJobs).
Suman al score cuando el objetivo es *Clientes para mis servicios*.

---

## Teléfonos de cualquier país, con bandera (v5.7)

Reconoce números de **todos los países** con la biblioteca `phonenumbers`
(reglas de numeración de Google, las mismas de Android/WhatsApp):
- Con código (+33, +49, 0044…) se respeta siempre y se formatea en estándar
  internacional (ej. `+34 612 34 56 78`, `+49 30 12345678`).
- Sin código, se usa el país de la zona/ciudad del lead (Berlín → Alemania,
  Lisboa → Portugal, París → Francia…) o el de **País de los números sin
  código** en la configuración (por defecto: automático).
- Los **celulares** de cualquier país se marcan como WhatsApp probable.
- La tabla muestra la **bandera** del país de cada número y el Excel trae la
  columna *País tel.* (código ISO: ES, DE, FR…).

Presets para Europa: zonas de Maps (capitales, Portugal, Francia, Italia,
Alemania, Reino Unido e Irlanda) y directorios por país (pagesjaunes.fr,
paginegialle.it, gelbeseiten.de, yell.com, goldenpages.ie, pai.pt,
goudengids.be, detelefoongids.nl). Escribe los nichos en el idioma del país
(ej. "Zahnarzt" en Alemania, "dentiste" en Francia) para mejores resultados,
y usa **🔍 probar fuente** antes de una corrida grande.

Banderas: fuente *Twemoji Country Flags* (TalkJS, MIT) con gráficos de
[Twemoji](https://github.com/twitter/twemoji) bajo licencia
[CC-BY 4.0](https://creativecommons.org/licenses/by/4.0/). Se incluye porque
Windows no dibuja los emojis de bandera.

---

## Informes PDF y mensajes con IA (v5.8)

### 📄 Informe de diagnóstico en PDF
Para cada prospecto (botón 📄 en la fila, o **📄 informes PDF** para toda la
lista filtrada) crea un PDF con **tu logo y color** (Ajustes → Mis datos):
- nota de 0 a 100 y resumen,
- lista de revisión: web, HTTPS, celular, velocidad, actualización,
  plataforma, tienda, WhatsApp/chat, analítica, SEO, Google Maps, contacto,
- capturas de su página en computador y celular,
- qué encontramos y qué recomendamos, en lenguaje de negocio,
- servicio recomendado y tus datos de contacto.
Si el negocio no tiene web, explica lo que ganaría con una. Todo sale de
información pública; no inventa cifras. Los PDF quedan en la carpeta
`informes` (dentro de la carpeta de exportación) y se adjuntan a mano al
correo o al WhatsApp.

### ✨ Mensajes con IA
Con tu clave de la API de Claude (Ajustes → Inteligencia artificial; se crea
en console.anthropic.com y se paga por uso) redacta un **WhatsApp y un correo
distintos para cada lead**, con lo que se sabe del negocio (decisor,
problemas de su web, señales, política de mascotas) y en el **idioma de su
país** (español, inglés, francés, alemán, italiano, portugués, neerlandés…).
Botón ✨ en la fila para ver, editar o redactar de nuevo; **✨ mensajes IA**
para toda la lista filtrada (máx. 200). Si el lead ya tiene informe PDF, el
mensaje lo menciona como adjunto. Los botones WhatsApp y Correo usan el
mensaje de la IA en el primer contacto y tu plantilla de seguimiento después.
La clave se guarda solo en este computador.

---

## Plataforma de contacto: envío, secuencias y respuestas (v5.9)

### 📨 Correo de envío (Ajustes)
Conecta Gmail / Google Workspace, Outlook / Microsoft 365, Zoho o el correo de
tu dominio con una **contraseña de aplicación** (se guarda cifrada con tu
usuario de Windows). Botones: *probar conexión*, *enviarme una prueba* y
*revisar respuestas*. Recomendado: un **dominio secundario** solo para
prospección, con SPF, DKIM y DMARC, para no arriesgar tu correo principal.

Cuidado de la reputación: máximo de correos por día, envío solo en **horario
laboral del país del lead** (y opcionalmente de lunes a viernes), pausa
aleatoria entre correos, texto plano, cabecera List-Unsubscribe.

### 🔁 Secuencias
Botón **📨 a secuencia** sobre la lista filtrada. Pasos (editables):
día 0 primer correo (mensaje ✨ de IA si existe, si no tu plantilla; con el
informe PDF adjunto), día 3 seguimiento, día 7 último mensaje, todos en el
mismo hilo. Activa **📨 envío automático** en la barra lateral: la app envía
mientras está abierta. Bajo la etapa de cada lead se ve su estado
(paso 2/3 · fecha, respondió, rebotó, baja…); clic para ver la conversación,
pausar o quitar.

### 📥 Respuestas, rebotes y bajas
Cada 5 minutos lee tu bandeja (IMAP, solo lectura):
- **respuesta** → detiene la secuencia, pasa a *Respondió* y la clasifica
  (🔥 interesado, 💬 pide info, ⏳ ahora no, ✋ no interesado, ⛔ baja) con IA
  si hay clave o por palabras clave. Filtro **📥 Respondieron**.
- **rebote** → detiene la secuencia de ese lead.
- **fuera de oficina** → se registra y la secuencia sigue.
- **baja** → entra a la **lista de bajas** global (Ajustes), que nunca recibe
  correos en ningún perfil. Puedes agregar correos o `@dominios` a mano.

---

## Aviso legal

Extraer datos de Google Maps, Booking o Airbnb va contra sus Términos de
Servicio y pueden bloquear el acceso. Úsalo con datos públicos de negocios y cumpliendo la ley de
protección de datos y de comunicaciones comerciales aplicable (en Colombia, Ley 1581 de 2012 / Habeas Data;
en República Dominicana, Ley 172-13). Publica un negocio solo con su permiso.
La venta de la herramienta o de los datos es responsabilidad de quien la opera.
