# Auditoría de cierre — Lead Scraper v6.0.0

Fecha: 10 de diciembre de 2026 · Alcance: rama `main` (aplicación de escritorio,
~8.700 líneas en 30 archivos Python + la interfaz `web/index.html`).

## Resumen

| Severidad | Hallazgos | Estado |
|---|---|---|
| Crítica | 2 | Corregidos y verificados con pruebas que reproducen el fallo |
| Alta | 3 | Corregidos |
| Media / baja | 4 | Corregidos |
| Aceptados (documentados) | 5 | Sin cambio, con justificación |
| Fuera de `main` (rama `android-app`) | 3 | **Requieren acción tuya** |

Análisis estático (`ruff`): sin errores. Seguridad (`bandit`): solo quedan los usos
aceptados de `verify=False` explicados abajo. Todas las pruebas pasan.

---

## Críticos (corregidos)

### 1. Inyección de código en la interfaz con datos extraídos de internet
Los botones de cada fila armaban JavaScript con la URL del lead
(`onclick="verIA('…')"`) y la función de escape no cubría la comilla simple. En la
hoja editable ni siquiera se escapaba. Además, los enlaces de "web" y "ver ficha"
aceptaban direcciones `javascript:`.

- **Efecto real:** los negocios con apóstrofo en Maps (ej. *McDonald's*) dejaban los
  botones de su fila sin funcionar; y quien controle el nombre/URL de un negocio
  podía ejecutar código dentro de la app, con acceso a sus funciones (enviar
  correos, leer leads).
- **Verificado:** en la v5.9 la prueba logró ejecutar código inyectado y dejó activos
  dos enlaces `javascript:`; en la v6.0 no se ejecuta nada.
- **Corrección:** `jsq()` pasa los datos como texto JavaScript escapado en los 9
  manejadores; `esc()` ahora escapa `'`; `safeUrl()` solo permite `http(s)`,
  `mailto:` y `tel:`.

### 2. Cambios perdidos por escrituras simultáneas
El motor de envío leía `envios.json`, tardaba segundos enviando y guardaba el
archivo completo, borrando lo que la interfaz hubiera hecho mientras tanto. Lo mismo
con la lectura de respuestas, las etapas, los mensajes de IA y los informes.

- **Verificado:** en la v5.9, al inscribir 2 leads y pausar otro durante un envío, los
  tres cambios se perdían. En la v6.0 se conservan.
- **Corrección:** candado común `perfiles.LOCK` + `actualizar_json()` para todo
  "leer → modificar → guardar"; el motor prepara con candado, envía sin él y guarda
  solo los cambios de ese lead sobre el archivo recién leído.

## Altos (corregidos)

3. **Clave de la API de Claude en texto plano** (`ia.json`). Ahora se cifra con el
   usuario de Windows (DPAPI), igual que la contraseña del correo. Las claves ya
   guardadas se cifran solas al abrir la app.
4. **Cabeceras de correo.** Un asunto con saltos de línea o una dirección mal formada
   podían romper el envío o inyectar cabeceras. Ahora se valida la dirección y el
   asunto/remitente quedan en una sola línea.
5. **Instrucciones ocultas para la IA.** Los mensajes de IA se envían solos y usan
   datos de internet. Ahora cada dato va en una línea, limitado a 220 caracteres, y
   el modelo tiene la regla explícita de tratarlos como información, nunca como
   órdenes.

## Medios / bajos (corregidos)

6. `app.py` (interfaz antigua) abría archivos con `os.system` → `subprocess` sin shell.
7. Importaciones y variables sin uso eliminadas (`ruff` limpio).
8. Si la contraseña cifrada no se puede leer (otro usuario/equipo), la app lo dice
   claramente en vez de un error técnico.
9. Archivos sobrantes eliminados: `download` (copia de `.gitignore`) y
   `GUIA_LEAD_SCRAPER.md` (era una copia del código antiguo de `app.py`, no una guía).

## Aceptados (sin cambio)

- **`verify=False` al leer webs de negocios.** Necesario para auditar sitios con
  certificado vencido (justo los prospectos). Nunca se usa con la clave de IA ni con
  el correo: esas conexiones validan certificados.
- **Términos de servicio.** Extraer datos de Google Maps, Booking, Airbnb, Instagram o
  Facebook va contra sus términos; riesgo inherente al producto (ver Aviso legal).
- **Sitios externos cambian.** Los selectores pueden dejar de funcionar; para eso está
  🔍 *Probar fuente*.
- **El envío automático necesita la app abierta.**
- **No probado contra servicios reales desde la auditoría:** Gmail/Outlook, la API de
  Claude, Booking/Airbnb/directorios en vivo. Todo se probó con simulaciones y un
  servidor de correo real local; la primera corrida real es la prueba final.

## Fuera de `main`: rama `android-app` (requiere acción)

La rama tiene 31 commits (3–8 dic) con la app Android y el plugin *OLZ Prospectos*.
No se modificó. **El repositorio es público.**

1. **Crítico — clave de firma expuesta.** `android/app/olz-scraper.keystore` y sus
   contraseñas en `android/app/build.gradle`. Cualquiera puede firmar una APK como si
   fuera tuya. Hay que darla por comprometida: generar una clave nueva, guardarla
   como *secreto* de GitHub Actions, quitar el archivo y las contraseñas del repo.
2. **Revisar** `wordpress-plugin/tests/test_v1134.php`: usa un usuario real
   `@olzmedia.com` con una contraseña. Si no es ficticia, cámbiala.
3. **Recomendado:** hacer el repositorio privado si el programa se va a vender; hoy
   cualquiera puede ver y copiar todo el código.

Limpieza opcional: las ramas `v5.3…v5.9` ya están fusionadas y se pueden borrar.

## Pruebas ejecutadas (todas pasan)

| Área | Qué se comprobó |
|---|---|
| Seguridad interfaz | Ataque con apóstrofo, HTML en el nombre, URL con código y enlaces `javascript:` |
| Concurrencia | Inscribir y pausar durante un envío lento: no se pierde nada |
| Cifrado | Clave de API migrada y cifrada; contraseña de correo cifrada |
| Correo | Validación de direcciones, cabeceras limpias |
| Envíos y secuencias | Servidor SMTP real local: horario por país, adjunto, mismo hilo, respuesta, rebote, fuera de oficina, bajas por dominio |
| Fuentes | Google Maps (división de zonas), Booking, Airbnb, directorios, Instagram/Facebook |
| Auditoría web, IA, informes PDF | Puntajes, idiomas por país, PDF con capturas |
| Rendimiento | 6.000 leads: la tabla se dibuja en ~22 ms |
| Compilación | Python 3.11 compila todos los módulos; el `.exe` se construye en GitHub Actions |
