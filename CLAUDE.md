# Web de boda — bodabelennai.es

Web de la boda de Belén y Nai, sobre WordPress + Hostinger. Dos entregables propios:
child theme `astra-child-belen-nai` y plugin `rsvp-boda`. El encargo original completo
está en `prompt-claude-code-boda.md`; el plan de diseño/arquitectura detallado está en
`C:\Users\knigh\.claude\plans\c-users-knigh-desktop-proyectos-boda-bel-snappy-muffin.md`.

## Decisiones ya tomadas (no volver a preguntar)

- **Tema base: Astra** (no Twenty Twenty-Four) — es clásico (no FSE), usa header.php/footer.php
  como pide el encargo. Astra tiene que estar **instalado** en el servidor (aunque no activo)
  para que nuestro child theme funcione, porque su `style.css` declara `Template: astra`.
- **SMTP: Brevo** (elegido sobre Mailgun).
- **Antispam: solo honeypot**, sin Cloudflare Turnstile.
- **Sin aviso de WhatsApp al móvil** (CallMeBot/Twilio) al confirmar — el usuario dijo explícitamente
  que no le hace falta. No construir esto si se vuelve a mencionar el prompt original.
- **Permiso de acompañante (+1) por invitado**, no global: cada fila de `wp_rsvp_boda_invitados`
  tiene `permite_acompanantes`. El generador de enlaces los agrupa en dos bloques para pegar en
  WhatsApp ("Con +1" / "Sin +1"). Hay un ajuste global aparte solo para el caso raro de acceso
  sin enlace personalizado.
- **Se añadió un campo `email` opcional** al formulario (no estaba en la lista de campos del
  prompt original) porque el prompt sí pedía un correo de confirmación al invitado, y sin email
  no se podía enviar. Columna `email` en `wp_rsvp_boda`.
- **Tipografías cambiadas a Adobe Fonts (Typekit) el 2026-09-07**, sustituyendo a las Google Fonts
  autoalojadas del encargo original — decisión de Belén, que tiene cuenta de pago con esas fuentes
  ya compradas. Esto contradice a propósito el "cárgalas en local para no depender de terceros"
  del prompt original: Adobe no permite auto-alojar los archivos de fuente por licencia, así que
  la dependencia externa es inevitable si se usan estas fuentes. Ver detalle en la sección de
  cambios del 2026-09-07 más abajo.

## Arquitectura

- Todo el contenido editable (textos, fechas, IBAN, etc.) vive en el plugin, en la opción
  `rsvp_boda_settings` (Settings API), nunca en el theme ni en el Customizer.
- La base de datos (`wp_rsvp_boda`, `wp_rsvp_boda_invitados`) es la fuente de verdad; el email
  es siempre un aviso de mejor esfuerzo (nunca bloquea ni condiciona el guardado).
- Enlaces personalizados `?i=slug`: resuelven el invitado, precargan el formulario si ya
  respondió, y el permiso de acompañante se recalcula SIEMPRE en servidor a partir del slug
  (nunca se confía en el cliente).
- Dedup: upsert atómico por `guest_slug` (clave única) cuando hay enlace; cookie firmada
  (`rsvp_boda_edicion`) cuando no hay enlace; el panel marca por `nombre_normalizado` repetido
  como red de seguridad final.
- El `<form>` del RSVP lo pinta el plugin (`rsvp_boda_render_form()`), el theme solo lo invoca
  desde `template-parts/section-rsvp.php` — acoplamiento mínimo a propósito.

## Estado del despliegue (ir actualizando esta sección)

- **WordPress instalado y funcionando** en Hostinger sobre `bodabelennai.es`.
- Astra instalado, child theme `astra-child-belen-nai` activado, plugin `rsvp-boda` activado.
- Página "Boda" creada con la plantilla "Página de la boda", publicada en `/boda/` — **confirmado
  funcionando** (verificado visitando la URL: nav, cuenta atrás, ceremonia/banquete, formulario RSVP).
- **Página "Boda" fijada como portada estática** en Ajustes → Lectura — hecho.
- Pendiente: rellenar datos reales en **Boda → Ajustes generales** (menú propio del plugin,
  icono de corazón en la barra lateral de wp-admin).
- **Formulario RSVP funcionando en producción** (2026-10-02): el usuario lo probó tras subir los
  arreglos, y verificado con `curl`: la portada ya sale con `Cache-Control: no-store` /
  `X-LiteSpeed-Cache-Control: no-cache`, el JS del plugin con versión por `filemtime` y sin rastro
  del azulejo. Pendiente aún: comprobar en Boda → Confirmaciones que la respuesta de prueba se ve bien.
- **Repositorio en GitHub**: https://github.com/Gintoki64/boda-belen-nai (público, rama `main`).
  `.gitignore` excluye `cxonversacion.jpg` (captura privada de WhatsApp), `fondoPaginaBoda.jpg`
  original, `*.zip`, `public_html/` y `wp-config.php`. Ojo: es público — nunca commitear
  credenciales ni datos de invitados (CSV de importación, exportaciones). GitHub es solo copia del
  código; el despliegue real sigue siendo por FTP (FileZilla, sitio guardado como
  **"Boda Belen y nai"**, sin tilde — `filezilla.exe -c "0/Boda Belen y nai"`).
- Recomendado (no confirmado que se haya hecho): asignar la plantilla "Página de la boda" a la
  página "Boda" en el editor (Atributos de página → Plantilla); hoy funciona solo por el slug.
- Pendiente: configurar Brevo (SMTP + SPF/DKIM) y comprobar que llegan los correos.
- Pendiente: configurar exclusión de caché en LiteSpeed si Hostinger lo activa (ver plan) — causó
  el problema real de "guardo ajustes y no se ve en otros dispositivos" (2026-09-06); solución
  inmediata fue purgar caché desde hPanel, esto sigue pendiente de configurar de forma permanente.
- **Correcciones del 2026-09-06 ya subidas y confirmadas en producción** (2026-09-07, verificado
  con `curl` directo contra `bodabelennai.es` sin pasar por caché: `main.css` tiene el fondo floral
  y `Last-Modified` de esa fecha). `wp-content/` y `public_html/wp-content/` de este repo local
  vuelven a coincidir con el servidor real.
- **Acceso FTP configurado** (2026-09-07): FileZilla instalado, sitio guardado como "Boda Belen y
  nai" con la IP de Hostinger (no `ftp.bodabelennai.es`, la web pidió la IP directa). Usar esto
  para futuros despliegues en vez de zips + uploader del admin de WordPress — mucho más fiable.
- **La carpeta `public_html/` local desapareció** en algún momento tras configurar el FTP (ya no
  hacía falta como copia de inspección, con FTP se navega el servidor real directamente) — dejar
  de sincronizar ahí; el repo local de trabajo es solo `wp-content/`, y el despliegue real se hace
  por FTP directamente a `public_html/wp-content/...` en el servidor.

## Correcciones aplicadas 2026-09-06 (revisión con dos subagentes, pendientes de subir)

Theme `astra-child-belen-nai`:
- `functions.php` encolaba `astra/style.css`, que va vacío (Astra carga su CSS real por otra vía)
  — quitado, y las hojas propias ya no dependen de ese handle muerto.
- Versión de assets ahora se calcula por `filemtime()` (`boda_theme_asset_version()`) en vez de
  una constante fija `1.0.0`, para que un cambio en CSS/JS fuerce cache-busting real.
- El menú ("Nuestra historia", "Alojamiento", "Vestimenta") mostraba enlaces a secciones que no se
  llegan a pintar si el campo del admin está vacío (ancla rota) — ahora `header.php` y
  `page-boda.php` comparten las mismas comprobaciones que las template-parts
  (`boda_theme_hay_historia()`, `boda_theme_hay_alojamiento()`, `boda_theme_hay_vestimenta()` en
  `functions.php`), igual que ya se hacía con bus/regalo.
- Menú móvil: los enlaces fuera de pantalla eran alcanzables por teclado/lector de pantalla aunque
  el menú estuviera "cerrado" — ahora se marcan `inert` según el estado y el breakpoint
  (`assets/js/nav-anchors.js`). El texto accesible del botón también alterna "Abrir/Cerrar menú".
- El panel del menú móvil asumía una cabecera de 64px fijos (`top: 64px`) — ahora se mide la
  altura real de `.boda-cabecera` por JS y se guarda en `--boda-alto-cabecera` (con `64px` de
  fallback si no hay JS).
- **Fondo floral añadido**: `fondoPaginaBoda.jpg` (subido por el usuario a la raíz del proyecto)
  comprimido de 242KB a 40KB (560×396) y guardado como
  `assets/images/fondo-boda-pattern.jpg`; se aplica como fondo de `body` repetido, con un velo
  semitransparente del "blanco cal" encima (misma idea que el azulejo: siempre detrás, opacidad
  baja) en `assets/css/main.css`. Valores elegidos por el usuario tras probar una vista previa
  interactiva (artifact): velo al **60% de opacidad**, patrón a **600px**.

Plugin `rsvp-boda`:
- `class-rsvp-boda-ajax.php` (`procesar_acompanantes`): off-by-one que dejaba colarse 1
  acompañante cuando `limite_acompanantes` = 0 — el corte ahora se comprueba antes de añadir, no
  después.
- `class-rsvp-boda-invitados.php` (importación CSV): un CSV con BOM UTF-8 (típico de Excel/Sheets
  en Windows) hacía que la fila de cabecera "nombre" no se reconociera como tal y se importara
  como invitado — se descarta el BOM al abrir el archivo.
- `class-rsvp-boda-ajax.php` (`enviar_correos`): un fallo de envío ahora sí se registra con
  `RSVP_Boda_Logger::error()` (antes solo quedaba en una columna de la BD que nadie veía), y
  `email_error` se limpia si un reenvío posterior sí funciona.
- Nueva columna **"Email"** en Boda → Confirmaciones (`class-rsvp-boda-list-table.php`) que muestra
  "Enviado" o "Fallo de envío" (con el motivo en el `title`) por fila — antes no había forma de
  detectar desde el panel que Brevo hubiera dejado de funcionar.
- `class-rsvp-boda-admin.php`: los `require` de las vistas del admin pasaron a `require_once`
  (las vistas declaran funciones globales; con `require` a secas un doble include accidental
  habría sido un fatal error "Cannot redeclare function").

No se ha tocado nada de lo verificado como correcto: SQL preparado, recálculo en servidor del
permiso de acompañante, nombres de columnas/opciones, nonces/capabilities — todo bien en la
revisión.

## Cambios del 2026-09-07: tipografías de Belén + pase de diseño elegante (ya subidos y confirmados en producción)

- **Fuentes cambiadas a Adobe Fonts (Typekit)**, kit `https://use.typekit.net/gff0pqi.css` de la
  cuenta de Belén (ver conversación de WhatsApp reenviada, `cxonversacion.jpg` en la raíz del
  proyecto). Dos familias en el kit:
  - **`altesse-std-24pt`** (una sola variante, 400 regular) → titulares y nombres
    (`--boda-fuente-titulares`). Muy ornamentada: no tiene variante negrita, así que `h1,h2,h3`
    fijan `font-weight: 400` explícito para que el navegador no la "engorde" con negrita falsa.
  - **`the-seasons`** (300/400/700 + itálicas) → cuerpo (`--boda-fuente-cuerpo`). El primer
    párrafo de "Nuestra historia" usa el peso 300 (light) para un aire más editorial.
  - **Importante para Belén**: tiene que añadir `bodabelennai.es` como dominio autorizado del kit
    desde su cuenta de Adobe, o el navegador ignora las fuentes y cae al respaldo (Georgia).
  - Se borraron `assets/css/fonts.css` y toda la carpeta `assets/fonts/` del theme (las Google
    Fonts autoalojadas de antes, ya no se usan). `functions.php` ahora encola
    `https://use.typekit.net/gff0pqi.css` directamente y precontecta a `use.typekit.net` /
    `p.typekit.net` en `wp_head` en vez de precargar `.woff2` locales.
- **Legibilidad sobre el fondo floral**: con "The Seasons" (más fina que la Lora anterior) el
  texto costaba de leer directamente sobre el patrón, aunque estuviera al 60% de opacidad — se
  añadió una tarjeta semitransparente (`rgba(250,247,242,.92)`) a `.boda-seccion__contenido`, con
  un filete degradado dorado en el borde superior (misma idea aplicada también a las cajas de la
  cuenta atrás). La portada no lleva tarjeta (ya tenía su degradado + cajas blancas de la cuenta
  atrás); ahí se usa `text-shadow` en su lugar sobre nombres/fecha/saludo.
- **Pase de diseño "invitación sobre tela"** (aprobado por el usuario tras ver una vista previa en
  Artifact con las fuentes y el fondo reales): filete dorado en tarjetas y cuenta atrás, regla
  dorada centrada bajo cada título de sección (`.boda-seccion__titulo::after`), números de la
  cuenta atrás con `font-variant-numeric: tabular-nums`, menú de escritorio en versalitas con
  tracking (el menú móvil se deja grande y sin versalitas, más fácil de tocar), y las etiquetas
  "Ceremonia"/"Banquete" reestilizadas como texto pequeño en mayúsculas en vez de titulares
  grandes (reaprovechando los `<h3>` que ya existían, sin tocar ningún PHP). Nuevo token de color
  `--boda-anil-suave` (#5c6f92) para texto secundario/etiquetas.
  - Simplificaciones respecto a la maqueta de la vista previa: sin divisor con rombo entre
    secciones (ya había suficiente ritmo con el filete dorado + el fondo asomando entre tarjetas);
    "Nuestra historia" no se fuerza a dos columnas texto+imagen porque admite una galería de
    varias fotos, no siempre una.
  - Todo esto son cambios solo de `assets/css/variables.css` y `assets/css/main.css` (más
    `functions.php` para las fuentes) — ninguna plantilla PHP nueva ni tocada más allá de eso.

## Fallos detectados en testeo real 2026-09-08 (corregidos)

- **`is_page_template('page-boda.php')` no es fiable en la portada estática**: `countdown.js` y
  `nav-anchors.js` estaban condicionados a esa comprobación en `boda_theme_enqueue_assets()`
  (`functions.php`) y por eso NUNCA se cargaban en `bodabelennai.es` (confirmado con `curl`: la
  etiqueta `<script>` no aparecía ni en el HTML) — la cuenta atrás mostraba `--` fijo y el menú
  móvil no abría. Se quitó la condición: los dos scripts se cargan siempre (ya comprueban ellos
  mismos si sus elementos existen en la página, así que es seguro). **Si en el futuro se vuelve a
  usar `is_page_template()` para cargar algo solo en la portada, probarlo primero contra la
  portada estática real, no solo contra `/boda/` con la URL directa.**
- **Costura visible del patrón floral cada 600px** ("se ven los cuadrados"): la foto
  `fondo-boda-pattern.jpg` no es una textura pensada para repetir sin unión, así que con el velo
  al 60% (elegido antes de ver el sitio real) se notaba el borde de cada repetición. Subido el
  velo a **88% de opacidad** en `body` (`assets/css/main.css`) — deja solo una insinuación del
  patrón y la costura deja de notarse.

## Fallo crítico del RSVP detectado 2026-10-02 (corregido, subido y confirmado en producción)

- **El formulario no se podía enviar en producción**: la portada salía cacheada por LiteSpeed
  (`X-LiteSpeed-Cache: hit`) con un nonce caducado → `admin-ajax.php` respondía `-1` (403) y el
  invitado veía "problema de conexión". Causa: la página "Boda" (id 6) **no tiene asignada la
  plantilla en el editor** (`"template": ""` en la REST API); se pinta con `page-boda.php` solo
  porque su slug es `boda` (jerarquía `page-{slug}.php`), así que `is_page_template()` es falso
  y la exclusión de caché no se aplicaba. **No cambiar el slug de la página "Boda".**
- Arreglos: `class-rsvp-boda-cache.php` decide por `template_include` (plantilla real) y
  `rsvp_boda_render_form()` además marca no-cache para LiteSpeed; el AJAX devuelve un nonce
  nuevo si el recibido caducó y el JS reintenta una vez; assets del plugin versionados por
  `filemtime()`; quitado `esc_html()` del mensaje de éxito (doble escape con apóstrofos);
  límite de acompañantes 0 ya no se convierte en 6 en el JS; `countdown.js` sin ReferenceError
  cuando la fecha ya pasó.

- **Azulejo sevillano eliminado del theme** (2026-10-02, a petición del usuario): borrados
  `assets/css/azulejo-pattern.css` e `inc/svg-azulejo.php`, y quitadas las llamadas a
  `boda_theme_pintar_azulejo()` en portada/ceremonia/regalo y el enqueue en `functions.php`.

- **Velo del fondo floral bajado a 40%** (`main.css`, `body`): el usuario lo eligió el
  2026-10-02 sabiendo que con menos velo puede volver a notarse la costura del patrón cada 600px.
  El texto ya es legible por las tarjetas de sección. No volver a subirlo sin preguntar.

## Cambios del 2026-10-06 (subidos por FTP y verificados el 2026-10-06; Brevo funcionando el 2026-10-08)

- **Dos enlaces generales** (decisión del usuario: en vez de dar de alta a cada invitado):
  la web a secas = sin +1; `?c=<clave>` = con +1. La clave es aleatoria, se guarda en la opción
  `rsvp_boda_clave_mas_uno` (aparte de `rsvp_boda_settings` para que guardar ajustes no la borre)
  y se vuelve a comprobar en el AJAX (campo oculto `acceso`). Se muestran arriba en
  Boda → Invitados y enlaces. Para que la web a secas sea de verdad "sin +1", el ajuste
  `permite_acompanantes_sin_enlace` tiene que estar desmarcado (la pantalla avisa si no).
  Los enlaces personales `?i=slug` siguen funcionando igual y tienen prioridad.
- **Canción visible en el panel**: columna "Canción", vista "Con canción" y lista desplegable
  "Canciones pedidas" con botón de copiar (para el DJ) en Boda → Confirmaciones. Antes solo
  estaba en la BD/CSV.
- **Correos**: aviso a la pareja distingue "Nueva confirmación: Nombre" de "Cambio en una
  confirmación: Nombre" (y lo mismo en el correo al invitado); `Reply-To` al invitado; el motivo
  real del fallo (`wp_mail_failed`) se guarda en `email_error`; arreglado que a quien no dejaba
  email se le marcaba "Fallo de envío"; puerto 465 usa SSL; botón "Enviar correo de prueba" al
  final de Ajustes generales. Brevo configurado: dominio autenticado (TXT brevo-code, DKIM brevo1/brevo2, DMARC), buzón `boda@bodabelennai.es` creado en Hostinger, correo de prueba recibido. Pendiente: verificar el remitente `boda@bodabelennai.es` en Brevo (mientras no lo esté, Brevo lo reescribe como `boda@12374477.brevosend.com`).

## Cambios del 2026-10-08 (revisión con Claude in Chrome)

- **Ajustes generales tocados directamente en producción** (guardados y verificados en la web):
  desmarcado `permite_acompanantes_sin_enlace` (estaba activado y la web a secas dejaba poner +6);
  `bus_paradas` pasado al formato `Parada;Hora` (Nervión Plaza;10:30 / Torneo;10:45 — **horas de
  ejemplo**); corregido "e sun pueblo" / "habra" en aparcamiento. Rellenados **con contenido de
  ejemplo** (el usuario lo pidió para ver cómo queda; revisar antes de la boda): mapas embebidos
  de ceremonia y banquete, dirección del banquete ("Lucena del Puerto, Huelva"), alojamiento,
  vestimenta, texto y titular de regalos, título/descripción para compartir. **IBAN sin rellenar**
  (lo tiene que poner el usuario). Los campos que ya tenían texto no se tocaron.
- **Fechas legibles** ("13 de febrero de 2027"): nueva `rsvp_boda_fecha_legible()` en
  `helpers.php` del plugin, usada en portada, pie, sección RSVP y correo al invitado.
  **Subir primero el plugin** (`helpers.php`) y después el theme: el theme llama a esa función.
  - Al subirlo hubo un **"Ha habido un error crítico en esta web"** (portada 500, wp-admin sí
    cargaba): el theme nuevo ya estaba en el servidor pero `helpers.php` no se había sobrescrito.
    Se arregló volviendo a subir `helpers.php` (debe pesar 6945 bytes). **Subido y verificado en
    producción** con `curl`: la portada dice "13 de febrero de 2027" y el RSVP "13 de enero de 2027".
  - Copia de los 4 archivos anteriores (por si hay que revertir) en
    `C:\Users\knigh\Desktop\boda-revertir-fechas\`; ya no hace falta, se puede borrar.
  - Lección: cualquier función nueva del plugin que use el theme → comprobar tras subir que la
    portada responde 200 antes de dar el despliegue por bueno.

## Cambios del 2026-10-13 (subidos por FTPS y verificados en producción el mismo día)

- **Nueva página Boda → Mesas** (`includes/class-rsvp-boda-mesas.php`, `admin/view-mesas.php`,
  `assets/js/rsvp-boda-mesas.js`): nº de mesas + comensales por defecto (solo se aplica a mesas
  nuevas; cada mesa tiene nombre y capacidad propios), arrastrar con jQuery UI sortable o tocar
  tarjeta → tocar mesa (móvil), personas añadidas a mano, imprimir. Aparecen los confirmados con
  "sí" y cada acompañante como tarjeta aparte. Todo en la opción `rsvp_boda_mesas` (autoload no),
  claves de persona `r{respuesta_id}-{n}` (0 = titular) y `m{id}` (a mano). Control de versión:
  si Belén y Nai guardan a la vez, el segundo recibe 409 "Otra persona ha cambiado las mesas".
  Probado en producción (arrastrar, tocar, guardar, recargar, conflicto) y dejado vacío.
- **Arreglos de los dos enlaces / formulario**: quien confirmó con `?c` y vuelve por la web a secas
  (cookie) ya no pierde sus acompañantes (`rsvp_boda_respuesta_conserva_acompanantes()`, misma
  regla en render y AJAX); si llegan acompañantes sin permiso → error, nunca se descartan en
  silencio; JS conserva nombres al cambiar el número y al pasar No → Sí; botón "¿No eres X? Enviar
  una respuesta nueva" (campo `nueva=1`, crea fila nueva en vez de sobrescribir); botón "Generar
  un enlace +1 nuevo" en Invitados y enlaces (el enlace `?c` viejo deja de dar +1); límites de
  longitud en servidor; el correo al invitado incluye su enlace para volver.
- Segunda tanda (mismo día): **columna nueva `con_mas_uno`** en `wp_rsvp_boda` (DB version
  1.1.0) — se guarda si la respuesta se envió con permiso de +1, para que quien contestó "No" con
  el enlace `?c` y luego vuelve por la web a secas pueda cambiar a "Sí" con acompañantes. Si se
  baja `limite_acompanantes`, quien ya tenía más guardados los conserva al editar
  (`rsvp_boda_limite_acompanantes()`). En Mesas, "Aplicar" cambia también la capacidad de las mesas
  que seguían con la capacidad por defecto anterior (las ajustadas a mano se respetan). El CSS de
  impresión solo afecta a la página de Mesas. **Orden de subida con cambios de esquema**: primero
  el activator, luego `rsvp-boda.php` con la versión subida, cargar la web (migra) y por último el
  código que usa la columna nueva.
- Theme: `boda_theme_fecha_legible()` (functions.php) envuelve la función del plugin con
  `function_exists` → subir el theme antes que el plugin ya no da error 500.
- **Despliegue sin FileZilla**: `curl --ssl-reqd -k --netrc-file <tmp> -T archivo
  ftp://<IP>/domains/bodabelennai.es/public_html/wp-content/...` (ojo: la raíz FTP es la cuenta,
  el sitio está en `domains/bodabelennai.es/public_html/`). Credenciales sacadas en el momento
  del sitio guardado de FileZilla a un netrc temporal en el scratchpad, borrado al terminar. Antes
  de subir, descargar copia de los archivos remotos; después, comparar con `cmp` y comprobar 200.
- PHP CLI local disponible para `php -l`:
  `C:\Users\knigh\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe`.

## Claude in Chrome (desde el 2026-10-08)

- **Se puede usar Claude in Chrome para todo en este proyecto**: revisar la web pública, leer y
  cambiar **Boda → Ajustes generales** en wp-admin (el usuario inicia sesión; Claude nunca mete
  contraseñas) y verificar en la web real tras cada cambio. Probado el 2026-10-08 con éxito.
- Trucos aprendidos:
  - La página de ajustes caduca si lleva mucho rato abierta ("El enlace que has seguido ha
    caducado" al guardar) → recargar `wp-admin/admin.php?page=rsvp-boda-ajustes` justo antes de
    rellenar y guardar.
  - Los campos se rellenan por JS con `[name="rsvp_boda_settings[clave]"]`; los de contenido
    enriquecido (`alojamiento_html`, `vestimenta_html`, historia) son TinyMCE: usar
    `tinymce.get(id).setContent(...)` + `.save()`.
  - `read_page`/`find` fallan en wp-admin ("Page script returned empty result"); usar
    `javascript_tool` y `get_page_text`.
  - La ventana de Chrome está maximizada y `resize_window` no la cambia → la vista móvil no se
    puede probar así.
  - Al enviar el RSVP desde ese Chrome, la cookie `rsvp_boda_edicion` hace que se **sobrescriba**
    la respuesta de prueba anterior del usuario, no se crea una nueva. El envío real en producción
    lo bloqueó el modo automático; pedir permiso explícito o que lo envíe el usuario.
- Sigue pendiente: **IBAN** (Claude no puede introducir números de cuenta, lo pone el usuario),
  horas reales de las paradas del bus, y probar un envío real del RSVP.

## Qué dar de baja cuando acabe la boda (lista pedida por el usuario el 2026-10-08)

Ordenado por importancia: primero lo que cuesta dinero, luego datos personales, luego el resto.

**Cuesta dinero (se renueva solo si no se cancela):**
1. **Hosting de Hostinger**: hPanel → Facturación → Suscripciones → desactivar la renovación
   automática del plan de hosting.
2. **Dominio `bodabelennai.es`**: misma pantalla de suscripciones, desactivar la renovación
   automática del dominio (o dejarlo caducar). Si se quiere conservar la web de recuerdo, mantener
   solo esto y el hosting.
3. **Buzón `boda@bodabelennai.es`** (hPanel → Emails): es gratuito con el hosting, pero muere con
   él. Antes, revisar si hay respuestas de invitados que guardar.

**Datos personales de invitados (teléfonos, emails, alergias = datos de salud):**
4. Exportar a CSV lo que se quiera guardar (Boda → Confirmaciones → Exportar a CSV).
5. Borrar los datos: el plugin solo borra sus tablas al desinstalarlo si antes se añade
   `define( 'RSVP_BODA_BORRAR_AL_DESINSTALAR', true );` en `wp-config.php` (sin eso, desinstalar
   NO borra nada, a propósito). Con la constante puesta: Plugins → desactivar "RSVP Boda" → Borrar.
   Si se cancela el hosting entero, los datos se van con él igualmente.
6. **Brevo** guarda copia de los correos enviados (nombres y emails de invitados): borrar la
   cuenta en app.brevo.com → tu nombre → Ajustes de cuenta → eliminar cuenta (cuenta de
   la cuenta de Gmail con la que se registró en Brevo, plan gratuito, no cobra nada).

**Gratis, pero conviene cerrarlo:**
7. **Brevo**: si no se borra la cuenta, al menos borrar la clave SMTP "BodaBelenNai" (SMTP y API
   → SMTP; caduca sola el 2027-10-06).
8. **Registros DNS de Brevo** en hPanel → Dominios → DNS (solo si se mantiene el dominio): TXT `@`
   `brevo-code:…`, CNAME `brevo1._domainkey`, CNAME `brevo2._domainkey`, TXT `_dmarc`.
9. **Adobe Fonts** (cuenta de Belén): quitar `bodabelennai.es` de los dominios del kit `gff0pqi`,
   o borrar el kit.
10. **GitHub**: el repo `Gintoki64/boda-belen-nai` es público — archivarlo o pasarlo a privado
    (Settings → General → Danger Zone).
11. **FileZilla**: borrar el sitio guardado "Boda Belen y nai" (guarda la contraseña FTP en el PC).
12. Borrar la copia local de `public_html` con `wp-config.php` real si vuelve a aparecer por aquí.

## Cosas ya resueltas durante el despliegue (por si se repiten)

- **Hostinger tiene DOS capas de caché independientes**: la de LiteSpeed/WordPress (la que se
  purga desde la sección "Caché" de hPanel) y un CDN de borde (`hcdn`, visible en la cabecera
  `Server: hcdn` / `x-hcdn-cache-status` de cualquier respuesta) con `Cache-Control: max-age=604800`
  para estáticos. Purgar solo la primera no basta: si tras subir cambios el sitio no se actualiza
  pero **el modo "Personalizar" del Customizer de WordPress sí muestra la versión nueva** (el
  Customizer siempre pide la página sin caché), es justo esta segunda capa — buscar "CDN" en
  hPanel (aparte de "Caché") y purgar ahí también, o esperar/probar desde otra red.
- **Al subir carpetas por FTP (FileZilla) o extraer un zip en el Administrador de archivos, es
  fácil crear una carpeta duplicada anidada** (`themes/astra-child-belen-nai/astra-child-belen-nai/...`)
  si el panel remoto/la ubicación de extracción ya está *dentro* de la carpeta destino en vez de
  en su carpeta padre — pasó dos veces en el despliegue del 2026-09-07 (plugin y theme). Antes de
  arrastrar/extraer, comprobar siempre que la ruta mostrada es la carpeta **padre** (p. ej.
  `wp-content/themes`, no `wp-content/themes/astra-child-belen-nai`). Para diagnosticar desde
  fuera sin depender de lo que el usuario cree ver: pedir con `curl` la ruta anidada sospechosa
  directamente (`.../astra-child-belen-nai/astra-child-belen-nai/...`) — si responde 200, ahí está
  el problema.
- Al principio se subió solo `wp-content` sin el resto de WordPress → daba una página de error
  genérica ("This Page Does Not Exist") en cualquier URL de `/wp-admin`. Se resolvió instalando
  WordPress de verdad desde hPanel.
- El usuario no es muy familiar con la navegación del admin de WordPress (confundió rutas de
  archivos con URLs del admin, y no sabía distinguir un tema que hay que buscar en el repositorio
  de WordPress.org de uno que ya está subido a mano) — dar pasos muy explícitos y verificables
  (qué menú, qué icono, qué texto busca) en vez de dar por hecho que sabe moverse por wp-admin.
- Se descargó una copia completa de `public_html` (WordPress real de Hostinger, con
  `wp-config.php` y claves reales) a esta carpeta local para poder inspeccionarla — **contiene
  credenciales reales de producción**, no subir esta carpeta a git ni a ningún sitio tal cual.
- Verificado con `diff -rq` que los archivos subidos a Hostinger son idénticos a los de este
  repo local (sin corrupción en la subida por gestor de archivos).

## Archivos que no están en el repo (generados/pendientes)

- `assets/images/og-default.jpg` en el theme: imagen de repuesto generada con Pillow
  (1200x630, "Belén & Nai"), sustituir por foto real desde Ajustes generales cuando la tengan.
- `rsvp-boda.zip` y `astra-child-belen-nai.zip` en `wp-content/plugins/` y `wp-content/themes/`
  respectivamente: zips listos para subir vía el uploader de WordPress si hace falta volver a
  desplegar.

## Cambio del 2026-10-27 (subido por FTPS y verificado en producción con Chrome)

- **Fondo nuevo "olivo y clavel"** (`Desktop\proyectos\fondoOlivoClavel.png`, 2480×1628) sustituye a
  `fondo-boda-pattern.jpg` (que se queda en el servidor sin uso). Ya **no se repite**: va una
  sola vez en `body::before` (`position: fixed; inset: 0; z-index: -1; background-size: cover`),
  así no hay costuras y el fondo queda fijo también en móvil sin los tirones de
  `background-attachment: fixed`. Dos tamaños: `fondo-olivo-clavel-movil.jpg` (1400px, ~230 KB)
  por defecto y `fondo-olivo-clavel.jpg` (2200px, ~450 KB) desde 782px.
- **Velo bajado a 25%** (antes 40%) para que se vea el azul de la acuarela; el texto se lee por
  las tarjetas.
- **Portada**: el degradado dorado (sobre el azul quedaba verdoso) se cambió por un halo crema
  radial detrás de nombres/fecha (`.boda-seccion--portada`).
- **FTPS con verificación TLS**: el certificado del FTP de Hostinger es `*.hstgr.io`, no la IP.
  Conectar con `curl --ssl-reqd --connect-to "ftp.hstgr.io:21:<IP>:21"` y URL
  `ftp://ftp.hstgr.io/...` (netrc con `machine ftp.hstgr.io`) — sin `-k`.
- **Botones y espaciado** (mismo día, subido y verificado): `.boda-boton` y el botón de enviar
  del RSVP (`.rsvp-boda-form .rsvp-boda-boton-enviar`, vestido desde el theme, no desde el plugin)
  pasan a añil con filete dorado interior (`box-shadow` inset), versalitas espaciadas y radio 3px;
  el secundario ("Copiar IBAN") solo contorno. Campos del formulario con borde añil suave y
  `accent-color` añil. Aviso "Ya habías confirmado…"/plazo cerrado: blanco con filete dorado a la
  izquierda en vez de amarillo. `--boda-espaciado-seccion` bajado a `clamp(0.9rem, 2.5vw, 1.5rem)`
  (tarjetas más juntas) y `.boda-seccion__titulo` subido a `clamp(2.4rem, 7vw, 3.4rem)`.
- **Tercera tanda** (mismo día, subida y verificada): en móvil el fondo es la ilustración
  **girada 90°** (`fondo-olivo-clavel-movil-vertical.jpg`, 1200×1828) — con la apaisada, `cover`
  en pantalla alta dejaba las flores enormes. Se probó apilarla con su reflejo y se descartó (la
  unión en espejo se notaba). `fondo-olivo-clavel-movil.jpg` queda sin uso. **Texto en negro
  (`#1a1a1a`) como prueba** del usuario: `--boda-color-texto` / `--boda-color-texto-suave` en
  `variables.css` (volver al azul = `var(--boda-anil)` / `var(--boda-anil-suave)`); botones siguen
  añil. Halo crema de la portada reforzado (0.92 centro / 0.6 a mitad).
- **El usuario autoriza subir a producción cada cambio que pida** (2026-10-27), sin preguntar.

## Cambios del 2026-10-28: alergias por acompañante + revisión de seguridad (subidos y verificados)

- **Alergias por acompañante**: la columna `acompanantes` (JSON) pasa de lista de nombres a lista
  de `{"nombre","alergias"}`. Leer SIEMPRE con `rsvp_boda_decodificar_acompanantes()` (helpers.php),
  que acepta también el formato antiguo (strings), y pintar con `rsvp_boda_acompanantes_texto()`.
  El formulario envía `acompanantes[]` y `acompanantes_alergias[]` en paralelo; el campo general
  pasa a "Tus alergias…" (del titular). Confirmaciones muestra en "Acompañantes" el número y debajo
  cada nombre con sus alergias en rojo; la vista "Con alergias" incluye las de acompañantes
  (REGEXP sobre el JSON); CSV, correo a la pareja y Mesas también las llevan.
- **Seguridad** (informe de otra IA reenviado por el usuario):
  - Log público `uploads/rsvp-boda-errores.log` (respondía 206 desde internet): el logger ya solo
    usa `error_log()`; el fichero se **movió** (no borrado) a `domains/bodabelennai.es/
    rsvp-boda-errores-NO-PUBLICO.log`, fuera de `public_html` — que el usuario lo borre desde
    el Administrador de archivos cuando quiera.
  - Límite de envíos: `MAX_ENVIOS_POR_HORA = 15` por huella de IP (transient) en el AJAX.
  - Slugs personales con 6 caracteres aleatorios (`rsvp_boda_generar_slug_unico`). No había
    ningún invitado con enlace personal, así que no hubo que regenerar nada.
  - CSV: `neutralizar_formula_csv()` antepone `'` a valores que empiezan por = + - @ tab o CR.
  - **Pendiente del usuario**: clave SMTP de Brevo a `wp-config.php` como `RSVP_BODA_SMTP_CLAVE`
    y vaciar el campo; comprobar en hPanel la "Build Date" de PHP (≥ 21-10-2026), que no es VPS y
    subir a PHP 8.3+ si está en 8.2 o anterior.
  - El repo de GitHub se queda **público** por decisión del usuario (2026-10-28).
- **Menú infantil solo por acompañante** (mismo día, subido y verificado): quitada la pregunta
  general "¿Necesitáis menú infantil?" (el titular es adulto). Cada acompañante tiene la casilla
  `acompanantes_infantil[]` con su posición como valor (las no marcadas no se envían). En el JSON,
  `menu_infantil` true/false por acompañante (null = respuesta antigua). La columna
  `menu_infantil` de la respuesta se calcula ("si" si algún acompañante lo lleva) para contadores
  y filtros. Panel/CSV/correo: `rsvp_boda_menu_infantil_texto()` (nombres, o "Sí"/"No" en
  antiguas). Mesas: en respuestas antiguas sigue marcando al titular.
- **Relación de cada acompañante con quien rellena** (mismo día, subido y verificado): desplegable
  obligatorio "Es tu…" (`acompanantes_relacion[]`: pareja, hijo, familiar, amigo, otro), validado en
  servidor con `rsvp_boda_relaciones_acompanante()` (helpers.php; el JS repite la lista). Se ve en
  Confirmaciones "(hijo/a)", CSV/correo y Mesas ("pareja de X" en vez de "acompañante de X").
  Ojo: el usuario lo pidió como relación *con el titular*, no con la pareja de novios.
- **Color de letras de la invitación en papel** (mismo día, subido y verificado): `--boda-granate:
  #752a22` (= rgb 117,42,34, dato del usuario) para títulos, nombres de portada, cifras de la
  cuenta atrás, etiquetas Ceremonia/Banquete, enlace destacado del menú, botones (con filete
  dorado; hover `--boda-granate-claro: #8e3a2f`) y campos del formulario. Texto corrido en
  `#3d2622` (marrón muy oscuro de la misma gama) y secundario `#7a5c56` — sustituyen a la prueba
  en negro. El "&" de la portada en dorado `#b0822f`. Ya no se usan añil ni terracota en main.css.
- **Pantalla "¡Confirmación enviada!"** (mismo día, subido y verificado simulando la respuesta del
  servidor, sin envío real): tras un envío correcto `mostrarPantallaEnviada()` (rsvp-boda-form.js)
  oculta el formulario y pinta `#rsvp-boda-enviada` (círculo granate con ✓, título, mensaje del
  servidor, nota del correo si dejó email y botón "Modificar mi respuesta" que vuelve al formulario
  con los datos). Estilos en main.css del theme (`.rsvp-boda-enviada*`). Los errores siguen
  saliendo como antes en `#rsvp-boda-mensajes`.

## Cambios del 2026-11-08 (subidos por FTPS y verificados)

- **"Banquete" → "Celebración"** en la web (`section-ceremonia.php`: título "Ceremonia y celebración",
  etiqueta y título del mapa) y en las etiquetas de Ajustes generales. Las claves de opción siguen
  siendo `lugar_banquete` / `direccion_banquete` / `mapa_banquete_url` (no renombrar: perderían el valor).
- **Cuenta de regalos oculta tras un botón** (`section-regalo.php` + `nav-anchors.js` + main.css):
  "Ver número de cuenta" muestra la tarjeta con el IBAN en grupos de 4, el beneficiario
  (`regalo_titular`, etiqueta "Beneficiario") y "Copiar número" (copia sin espacios, `data-iban`).
  Solo se pinta si `regalo_iban` tiene valor. Ojo: `.boda-boton` con `display: block` pisa el
  atributo `hidden` → hace falta `.boda-regalo__mostrar[hidden] { display: none }`.
- Ajustes generales (hechos y verificados en la web): IBAN puesto por el usuario; beneficiario
  "Joaquín Machuca Baena o Belén Aparicio Castellano"; paradas "Jardines de Murillo" y "Villarrasa"
  **sin hora** (pendiente de que el usuario las dé; formato `Parada;Hora`); vestimenta dice "La
  celebración es en el campo". Las respuestas antiguas conservan "Nervión Plaza"/"Torneo".
- **Alojamiento recomendado** (2026-11-08, ajuste `alojamiento_html` cambiado en wp-admin y verificado):
  8 sitios sacados de Booking para la noche del 13 al 14-02-2027 (había disponibilidad), agrupados en
  "Al lado de la celebración" / "Cerca de Villarrasa" / "Moguer y Trigueros", con enlace a su ficha
  de Booking (URL limpia, sin parámetros de afiliado) y la nota de Booking de ese día. Sin precios
  (cambian). main.css: `.boda-contenido-libre h3` con estilo de etiqueta y enlaces granate con
  subrayado dorado.
- **Lugares reales** (2026-11-08, ajustes cambiados y verificados): ceremonia "Iglesia de San Vicente
  Mártir" (Villarrasa, Huelva), celebración "Convento de la Luz" (Lucena del Puerto, Huelva). Sin
  calle (no se encontró dirección exacta); los mapas embebidos buscan por nombre y marcan bien
  "Parroquia San Vicente Mártir" y "Convento De La Luz". Ojo: al lado está la "Hacienda de la Luz",
  otro sitio distinto.
- **"Joaquín" ⇄ "Nai" en la portada (2026-11-08; el 2026-11-30 el usuario dijo que se queda,
  es definitivo)**: en `section-portada.php` el `nombre_2` va dentro de un `<button data-cambio-nombre>`
  con los dos nombres apilados (apodo fijo `$apodo_2 = 'Nai'`). Al pulsar (JS en `nav-anchors.js`):
  el que sale se desvanece con desenfoque, destello dorado radial (`::after`, `boda-destello`), el que
  entra se "escribe" con `clip-path` de izquierda a derecha y el ancho del botón transiciona para
  recentrar el título. Pulsar otra vez vuelve. Pista: a los 3,5 s sin pulsar, brillo dorado una vez
  (`boda-pista`). Respeta `prefers-reduced-motion`. Para quitarlo: revertir el bloque del h1 en
  `section-portada.php` (el CSS/JS sobrantes no hacen nada sin el botón).

### Imagen de vista previa (Open Graph) — 2026-11-08
- `assets/images/og-invitacion.jpg` (1200×630) sustituye a `og-default.jpg` como reserva en `boda_theme_og_imagen_url()`: fondo de clavelinas + tarjeta crema con "Nos casamos", "Belén & Joaquín" en Altesse, fecha y "Villarrasa · Huelva".
- Se generó con Playwright sobre la web real (para usar las fuentes de Adobe) inyectando una capa y haciendo captura. Si se cambia, usar un nombre de archivo nuevo: WhatsApp cachea la imagen por URL.

### Página Boda → Menú — 2026-11-08
- `includes/class-rsvp-boda-menu.php` (carta fija en `catalogo()`, sacada de `menu convento de la luz vip 27 alquiler incluido .doc`; los ids de plato no se cambian nunca), `admin/view-menu.php`, `assets/js/rsvp-boda-menu.js`, CSS en `rsvp-boda-admin.css` (bloque "Menú").
- Estado en la opción `rsvp_boda_menu` (autoload no): por plato `b`/`n` (♥ Belén / ♥ Nai) y `e` (elegido; en secciones "uno" solo uno), `base` (menú 1–4: marca sus platos y pone su precio 98/103/108/113 €), `invitados`, `horas` extra de barra, `montaditos`, `notas`. Mismo control de versión 409 que Mesas.
- Precio orientativo: base + estaciones no incluidas en la base + barra libre 14 € + horas × 3,5 € (por persona) × invitados + montaditos por unidad, todo + IVA.
- Probado en producción (elegir base, votar, guardar, recargar) y dejado vacío.
- Cata (mismo día): marca `c` por plato con límite por grupo en `GRUPOS_CATA` (2026-11-10: 4 aperitivos fríos, 4 calientes, 5 entre primeros y segundos, 2 postres; saneado también en servidor). Recuadro "Para la cata" arriba del resumen, filtro "Para la cata" y botón "Imprimir cata" (hoja numerada con hueco para apuntar). "Imprimir menú" saca solo lo elegido, sin precios.

### Historia y contacto — 2026-11-08
- Historia: en escritorio, si la última foto queda sola en su fila (o solo hay una), va centrada (`:last-child:nth-child(odd)`).
- Contacto: dos teléfonos, `telefono_contacto` (Nai) y `telefono_contacto_2` (Belén; el número está guardado en los ajustes, no en el código). Se muestran como "600 11 22 33" con `boda_theme_telefono_legible()` (functions.php). Los mensajes de error del formulario siguen usando solo el de Nai.
- (Más tarde) OG v2: `og-invitacion-v2.jpg`, tarjeta con nombres en vertical dentro del cuadrado central (WhatsApp recorta la miniatura en cuadrado). `boda_theme_og_imagen()` devuelve [url, ancho, alto] y header.php añade og:image:width/height/secure_url/alt, og:locale y og:site_name. og-default.jpg y og-invitacion.jpg se sobrescribieron con la misma imagen. theme-color ahora es granate.

### Formulario con "No podré ir" — 2026-11-08
- Con asiste = no: se ocultan alergias, bus y canción (`#rsvp-boda-bloque-asistencia`) y el teléfono pasa a opcional (JS + `required` en la plantilla según la respuesta previa). En el servidor el teléfono solo es obligatorio si no es "no", y para "no" se guardan alergias y canción vacías y bus = no.
- Paradas: "Jardines de Murillo;Ubicación exacta y hora por confirmar" (ajuste `bus_paradas`).

## Cambios del 2026-11-30
- Joaquín ⇄ Nai en la portada: confirmado, se queda.
- Ajuste `regalo_texto` (wp-admin, verificado en la web) en tres líneas: "Vuestra presencia será nuestro
  mejor regalo, / pero si queréis ayudarnos a iniciar este nuevo capítulo de nuestras vidas, / podéis
  hacerlo en el siguiente número de cuenta:" (los saltos de línea se respetan con `nl2br`).
- Ajuste `alojamiento_html` rehecho (verificado en la web): 12 sitios, todos con disponibilidad en
  Booking para el 13→14-02-2027 (comprobado el 2026-11-30). Grupos: "Cerca de la celebración"
  (Lucena del Puerto, Bonares, Rociana), "Cerca de la iglesia (Villarrasa)" (La Palma ×2, Bollullos,
  Niebla) y "Moguer y Trigueros". Nuevos: Hotel León (La Palma), Hostal El Lirio (Bollullos), Casa
  rural deluxe (Bonares, sin nota: solo 2 opiniones) y Casa Dalia (Moguer). Descartados: La Casa del
  Castillo (Niebla, 310 €/noche, 1 opinión) y Apartamento El Encanto (Villarrasa, 495 €, sin opiniones).
- (Mismo día) A petición del usuario se quitaron las notas de Booking (los `<em>8,0</em>`) de todos los
  alojamientos: no volver a ponerlas.
- **Quitado "Cómo llegar y aparcamiento"** de `section-ceremonia.php` (subido y verificado). El ajuste
  `indicaciones_aparcamiento` sigue en wp-admin pero ya no se pinta.
- **Logo y mapa ilustrado** (subidos por FTPS y verificados en Chrome): originales del usuario en la raíz
  (`faviconLogo.jpeg`, `mapaConceptual.jpeg`, fondo negro). Convertidos con Pillow a granate `#752a22`
  sobre transparente (alfa = rojo/115; la silueta blanca de la Virgen del mapa queda granate) →
  `assets/images/logo-boda.png` (170², encima de los nombres en la portada, `.boda-portada__logo`),
  `mapa-boda.png` (1400×827, al principio de "Ceremonia y celebración", `.boda-ceremonia__ilustracion`,
  máx. 640px) e iconos `icono-32.png`, `icono-192.png`, `apple-touch-icon.png` (fondo crema), que
  header.php enlaza solo si no hay icono del sitio puesto en Personalizar.
- **"Bus" → "Autobús"** en todo lo visible (subido y verificado): título de la sección, pregunta del
  formulario, correo a la pareja, columna/filtros/resumen de Confirmaciones, CSV y etiquetas de Ajustes.
  Las claves (`bus_activado`, `necesita_bus`, `parada_bus`, `bus_paradas`…) no se tocan. Ojo: los
  textos de los ajustes (`bus_horario`, paradas) los escribe el usuario y no se cambiaron.
- **Mesas ⇄ Confirmaciones cuadran siempre** (subido y verificado en producción, sin guardar cambios en Mesas):
  - Claves de acompañante **por nombre**: `r{id}-a{8 hex de md5(nombre normalizado)}` (mismo nombre repetido
    en una respuesta → `…-{posición}`; sin nombre → `r{id}-{posición}`). Antes eran por posición y, si un
    invitado quitaba a su primer +1, el segundo heredaba su silla. Las claves antiguas se traducen solas al
    leer (`clave_antigua` en `personas()` + `filtrar_asignaciones()`). Cambiar el nombre de un +1 le quita
    la silla (vuelve a "Sin mesa"), a propósito: mejor eso que sentar a otra persona en silencio.
  - `RSVP_Boda_Mesas::resumen_confirmadas()` (misma lista que Mesas, con la mesa de cada uno) alimenta en
    Confirmaciones: "Personas que vienen" (N confirmaciones + M acompañantes), "Sin mesa todavía" (enlaza a
    Mesas) y "Personas con alergias". Debajo de cada nombre y de cada +1 sale "Mesa: X" o "Sin mesa".
  - +1 visible: en Confirmaciones etiqueta granate "+1" delante de cada acompañante; en Mesas insignia "+1",
    "+1 de Ana (pareja)" en el acompañante, "Viene con: …" en el titular y aviso rojo si el +1 está en otra
    mesa que su titular (o el titular aún sin mesa). La impresión también lo pone.
  - Plazas de autobús por parada = titular + sus +1, solo de quien viene (antes contaba respuestas, incluidas
    las de "No").
- **Alergias por persona** (Confirmaciones, desplegable "Alergias y menús especiales por persona", con
  "Copiar lista" para el catering): una línea por persona que viene (titular o "+1 de X") con alergia y/o
  menú infantil y su mesa. Sale de `resumen_confirmadas()`. Revisado: Confirmaciones, Mesas y CSV coinciden.
- **Repaso del formulario** (subido y verificado): "Tus alergias… (si tienes)" va justo después de "¿Asistes?"
  y antes de los acompañantes (antes salía debajo de ellos y se confundía con las del +1). Los bloques que se
  ocultan con "No podré ir" llevan `data-solo-si-asiste` (ya no es un solo id). "Número de acompañantes" →
  "¿Cuántas personas vienen contigo?"; cada +1 con título "Tu acompañante (N)" y "Nombre y apellidos".
- **Título de la pestaña**: `boda_theme_titulo_pestana()` (filtro `pre_get_document_title`, solo portada) →
  "Belén & Joaquín · 13 de febrero de 2027" (antes "bodabelennai").
- (Mismo día) Quitada del texto de alojamiento la frase "Todos tenían habitaciones libres en Booking… pero
  mejor reservad con tiempo." a petición del usuario. La intro acaba en "…celebración en Lucena del Puerto."
- **Hora de la celebración**: ajuste nuevo `hora_banquete` (tipo time, en "Ceremonia y celebración"; default en
  helpers.php) pintado bajo "Celebración" como la de la ceremonia. Puesto a 14:00 y verificado.
- "Alojamiento recomendado" → **"Alojamientos recomendados"** (título de la sección y de los ajustes).
- `alojamiento_html`: dos grupos, "Cerca de la celebración (Lucena del Puerto)" (8: Lucena, Bonares, Rociana,
  Moguer ×4, Trigueros) y "Cerca de la iglesia (Villarrasa)" (4). Ya no hay grupo "Moguer y Trigueros".
- `bus_horario` corregido (vosotros en todo, puntuación y comillas «»), manteniendo la broma de la canción.
- `bus_paradas`: "Villarrasa;Ubicación exacta y hora por confirmar" (igual que Jardines de Murillo). Las respuestas
  guardan solo el nombre de la parada, así que cambiar el texto tras el ";" no afecta a las ya enviadas.
- Alojamiento, frase final: "Si necesitáis ayuda para encontrar sitio, escribidnos." (sin la "Y").
- **Boda → Añadir confirmación** (subido; pantalla y "Editar" comprobados en producción, **guardado aún sin probar**):
  `admin/class-rsvp-boda-manual.php` (`RSVP_Boda_Manual`, acción admin-post `rsvp_boda_guardar_manual`) +
  `admin/view-anadir.php` (página `rsvp-boda-anadir`, con `&id=` edita). Para quien confirma por teléfono: crea
  o corrige una fila normal de `wp_rsvp_boda`, así que cuenta en Confirmaciones, Mesas, alergias, autobús y CSV.
  Sin correos. Las nuevas llevan `ip_hash = 'a-mano'` (badge "a mano" en Confirmaciones); al editar una de la
  web no se cambia la marca. Sin límite de +1 (hasta 6) ni teléfono obligatorio: lo decide la pareja. Avisa si
  ya hay otra respuesta con el mismo nombre normalizado.
  - Confirmaciones: botón "Añadir confirmación por teléfono" arriba y "Editar · Eliminar" en cada fila.
  - Mesas: "Añadir persona a mano" → "Añadir a alguien que no es invitado" con explicación (solo silla, no
    cuenta en nada más). Invitados: "Añadir invitado suelto" explica que crea un enlace para que confirme él.
- 2026-11-30 ~19:00: las respuestas de prueba antiguas (er pipipi, Francisco, Jesús) ya no están; hay dos de
  amigos (una con +1) sentadas en "froko". No las tocó Claude.
- **Autobús en "Ida" y "Vuelta"** (subido y verificado): ajuste nuevo `bus_vuelta` (textarea "Vuelta"); `bus_horario`
  pasa a llamarse "Texto de introducción" (la broma) y `bus_paradas` "Ida: paradas". La sección pinta intro → "IDA" +
  paradas → "VUELTA" + texto (etiquetas `.boda-transporte__tramo`, mismo estilo que Ceremonia/Celebración). Motivo:
  con solo el párrafo de la vuelta arriba, los invitados preguntaban si había ida. Vuelta: "Habrá dos autobuses de
  vuelta, que os llevarán a Villarrasa y a Sevilla: uno a las 21:00 y otro a las 00:00 (medianoche), cuando acabe la
  barra libre."
- Lista de invitados en **Google Sheets** ("Invitados boda Belén & Nai", Drive del novio, compartida como editora
  con Belén: su Gmail desde el 2026-12-01; a su Hotmail no le llegó el aviso y sigue como editora; privada). Es la buena; `invitados_final2_bonito.xlsx` (ignorado por git) queda de copia.
- **Correos a spam (2026-11-30) → resuelto dejando Brevo**: en el DNS ya no estaban los registros de Brevo (`brevo-code`,
  `brevo1/brevo2._domainkey`) y no se encontró con qué correo se registró la cuenta de Brevo (no es el Gmail del novio).
  **La web ahora manda por el buzón de Hostinger**: SMTP `smtp.hostinger.com`, puerto 465, usuario `boda@bodabelennai.es`,
  clave = **contraseña de aplicación "Web boda"** (hPanel → Emails → buzón → Contraseñas de aplicación; el buzón tiene 2FA).
  Correo de prueba recibido en Gmail con SPF, DKIM (`hostingermail-a`) y DMARC en pass. Si se borra esa contraseña de
  aplicación, la web deja de mandar correos. El plan de correo es "Starter Business Email Free Trial", **caduca 2027-10-08**.
  Al dar de baja: borrar la contraseña de aplicación "Web boda"; Brevo y sus DNS ya no hacen falta.

## Cambios del 2026-12-01
- Excel de invitados compartido también como editora con su Gmail (a la de Hotmail no le llegó el aviso).
- **Paradas del autobús alineadas en móvil** (main.css, subido por FTPS y verificado): `.boda-transporte__paradas li`
  en columna (nombre arriba, "Ubicación exacta y hora por confirmar" debajo) por debajo de 600px; en fila con el texto
  a la derecha a partir de 600px. Antes, con `space-between`, el texto empezaba en distinto sitio según lo largo del
  nombre ("Villarrasa" vs "Jardines de Murillo").
- **Mote de tuno** (subido por FTPS y verificado): columna nueva `mote VARCHAR(100) NOT NULL DEFAULT ''` en
  `wp_rsvp_boda` (DB version **1.2.0**). En el formulario, casilla "Soy tuno/a" (`es_tuno`) bajo el nombre que
  enseña "Tu mote en la tuna" (`mote`); el servidor solo guarda el mote con la casilla marcada (desmarcarla al
  editar lo borra). Solo del titular, no de los acompañantes. Se ve en Confirmaciones bajo el nombre
  ("Tuno/a: «X»", `.rsvp-boda-mote`) con vista "Tunos", en el CSV (columna "Mote de tuno"), en el correo a la
  pareja y en Añadir/Editar confirmación (campo "Mote de tuno/a"). Comprobado: la casilla abre el campo en la
  web y Confirmaciones/vista Tunos/Añadir cargan sin error; aún no hay ninguna respuesta con mote.
- **Mote también en Mesas** (subido y verificado: la página carga con sus 20 tarjetas y el JS nuevo): `personas()`
  lee `r.mote` y lo pasa en la persona titular (`mote`); la tarjeta lo pinta tras el nombre (`.rsvp-boda-mesas-persona__mote`,
  granate en cursiva, «X»), el buscador también encuentra por mote y la hoja de imprimir pone «Nombre «mote»».

## Cambios del 2026-12-23
- **Quitados los teléfonos de la portada** (subido por FTPS y verificado: 200 y ningún `tel:`): `page-boda.php` ya no
  carga `section-contacto.php`, por los bots de spam. El archivo se conserva. Los ajustes `telefono_contacto` y
  `telefono_contacto_2` **no se vacían**: los usan el correo al invitado, los avisos de error del formulario y el texto
  de plazo cerrado (que volverá a enseñar el teléfono de Nai en la web cuando se desactive el formulario).
- **Mesas conectada con "El salón"** (https://mesas.knight64.es, app en la Raspberry Pi; subido y verificado): plano del
  salón para ordenador y móvil. Los datos siguen solo aquí, en `rsvp_boda_mesas`. Se entra con el botón "Abrir el plano
  del salón" de Boda → Mesas (enlace firmado de 2 minutos). Todo lo demás de la app está en su README y en el wiki.
  - `RSVP_Boda_Mesas::aplicar_operaciones()` sustituye a guardar el estado entero y al 409: cada cambio es una operación
    pequeña (`sentar`, `mesa`, `quitar_mesa`, `manual`, `quitar_manual`, `comensales`) bajo `GET_LOCK`. La página Mesas ya no
    tiene botón Guardar: guarda sola y consulta cada 6 s. Las mesas tienen además `x`, `y`, `forma` y `giro`.
  - `class-rsvp-boda-mesas-app.php`: ruta REST `rsvp-boda/v1/mesas`, con la cabecera `X-Mesas-Clave`. La url y la clave están
    en `includes/conexion-mesas.php`, **solo en el servidor** (ignorado por git; no borrarlo al subir). Sin él, la ruta y el
    botón no existen.
  - **La ruta es solo POST, también para leer**: LiteSpeed cachea los GET de la API REST sin mirar la clave y enseñaría la
    lista de invitados a cualquiera. No añadir rutas GET con datos de invitados.
  - Al dar de baja la boda: borrar también `/var/www/mesas.knight64.es` en la Pi (guarda una copia en `.data/`).
