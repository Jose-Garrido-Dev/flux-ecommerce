# Revisión de seguridad OWASP — Fase 13

Revisión del código de Flux E-commerce contra el **OWASP Top 10 (2021)** y el **OWASP ASVS 4.0 nivel 2** en los puntos que aplican a una tienda. Fecha: 28-12-2026. Alcance: backend Laravel (API de la tienda, panel Filament, colas y tareas), tienda Next.js e instalación con Docker.

Cada punto indica qué se revisó, cómo está resuelto y con qué prueba automática se comprueba. Lo marcado **Corregido en la Fase 13** eran fallas reales encontradas en esta revisión.

## Resumen

| # | Categoría | Estado |
| --- | --- | --- |
| A01 | Control de acceso roto | Resuelto. **2 fallas corregidas** (escalada a superadministrador, toma de cuenta de un superadministrador) |
| A02 | Fallas criptográficas | Resuelto |
| A03 | Inyección | Resuelto. **1 falla corregida** (inyección de fórmulas en Excel y CSV) |
| A04 | Diseño inseguro | Resuelto, con riesgos aceptados documentados |
| A05 | Configuración insegura | Resuelto. **Cabeceras de seguridad agregadas**; portada de Laravel retirada. Fase 14: CORS limitado a la tienda y versión de Nginx oculta (escaneo ZAP) |
| A06 | Componentes vulnerables | Resuelto: 101 avisos en dependencias PHP y 2 en la tienda, hoy 0 |
| A07 | Fallas de identificación y autenticación | Resuelto. **Verificación en dos pasos** y límites de intentos por cuenta agregados |
| A08 | Fallas de integridad de software y datos | Resuelto |
| A09 | Fallas de registro y monitoreo | Resuelto. **Ingresos y fallos al panel ahora en Auditoría** |
| A10 | Falsificación de peticiones del lado del servidor (SSRF) | Riesgo bajo, aceptado y documentado |

Pruebas: `tests/Feature/Security/*` (5 archivos, 31 pruebas), `ManualsCoverageTest` y la prueba de idioma de las pantallas de seguridad, más las de cada módulo citadas abajo. Corren en cada cambio en GitHub Actions, en PostgreSQL.

## A01 — Control de acceso

- **Panel:** permisos `modulo.accion` por rol (spatie/laravel-permission) y una política por recurso; el botón oculto no basta, el servidor decide. Un usuario sin rol o desactivado no entra (se comprueba en cada petición). Pruebas: `AdminAccessTest`, y cada prueba de módulo con un rol sin permiso.
- **Corregido en la Fase 13 — escalada de privilegios:** un *Administrador de tienda* (con permiso para editar usuarios) podía asignarse a sí mismo o a otro el rol *Superadministrador técnico*. Ahora solo un superadministrador ve y asigna ese rol, y la lista de roles se valida en el servidor. Prueba: `UserManagementSecurityTest::test_store_admin_cannot_grant_the_super_admin_role` (falla con el código anterior).
- **Corregido en la Fase 13 — toma de cuenta:** el mismo rol podía cambiar el correo o la contraseña de un superadministrador. Ahora solo otro superadministrador puede modificarlo. Nadie cambia su propio estado ni sus propios roles. Pruebas: `test_store_admin_cannot_edit_a_super_admin`, `test_nobody_changes_their_own_roles_or_status`.
- **Tienda:** cada consulta de *Mi cuenta* filtra por el cliente del token (pedidos, direcciones, devoluciones). Los pedidos de invitado y los despachos se consultan con un enlace aleatorio de 40 caracteres guardado como hash. Pruebas: `CustomerAccountTest::test_guest_cart_joins_the_account_on_login_and_orders_are_private`, `StorefrontApiSecurityTest::test_a_customer_cannot_touch_another_customers_addresses`, `test_unknown_or_guessed_tokens_reveal_nothing`.
- **Asistente de IA:** solo herramientas de lectura; el estado del pedido solo con el enlace privado o la sesión del propio cliente (`AssistantGuardrailsTest`).
- **Archivos privados:** respaldos de devoluciones e informes exportados en `storage/app/private`, servidos solo con permiso.

## A02 — Criptografía

- Contraseñas con bcrypt (12 rondas). Credenciales de pasarelas, clave de IA y secreto de la verificación en dos pasos cifrados con `APP_KEY` (AES-256-CBC con MAC). Tokens de clientes, de pedidos y de conversación guardados como hash.
- Sesiones cifradas (`SESSION_ENCRYPT=true` por defecto desde la Fase 13) y cookie solo por HTTPS cuando `APP_URL` usa `https://`.
- HSTS por un año en el backend (por HTTPS) y en la tienda (en producción).
- Auditoría: los campos `password`, `token`, `secret`, `api_key`, `credentials` y `recovery_codes` se guardan como `[oculto]`. Prueba: `AdminMfaTest::test_secret_and_recovery_codes_are_encrypted_hidden_and_not_audited`.

## A03 — Inyección

- **SQL:** todas las consultas usan el constructor de consultas o Eloquent con parámetros. Las pocas expresiones `DB::raw` usan solo nombres de columnas fijos del código. La búsqueda escapa `%` y `_`. Prueba: `StorefrontApiSecurityTest::test_injection_like_input_is_treated_as_text`.
- **XSS:** el panel usa Blade y Filament (escapan por defecto). La tienda es React (escapa por defecto); el HTML que se inserta tal cual viene de:
  - descripciones de productos: etiquetas permitidas y **sin ningún atributo** (`ProductPresenter::sanitize`);
  - páginas, preguntas frecuentes y blog: Markdown con el HTML del autor escapado y enlaces inseguros bloqueados;
  - datos estructurados JSON-LD: `<` escapado.
  - Correos: variables de las plantillas escapadas (`EmailDeliveryTest`).
- **Corregido en la Fase 13 — inyección de fórmulas:** un cliente o un producto con un nombre como `=HYPERLINK(...)` se convertía en fórmula al abrir los informes en Excel (OpenSpout convierte en fórmula todo texto que empieza con `=`). Ahora las celdas de texto se escriben siempre como texto en XLSX y, en CSV, los textos que empiezan con `= + - @` llevan un apóstrofo delante (la importación lo quita). Aplica a informes, exportación del catálogo y lista del boletín. Prueba: `SpreadsheetInjectionTest`.
- **IA (inyección de instrucciones):** el contenido de la tienda va al modelo como dato limpio y las herramientas validan sus argumentos; aunque el modelo fuera engañado, no tiene herramientas que cambien nada (`AssistantGuardrailsTest`).

## A04 — Diseño

- Precios, totales, descuentos e impuestos se calculan siempre en el servidor; el total que envía el navegador se ignora (`CheckoutApiTest::test_changed_total_returns_price_changed_without_creating_the_order`).
- El regreso desde Webpay nunca marca pagado por sí solo: se confirma con Transbank comparando monto y orden de compra (`WebpayPaymentTest`).
- Stock con bloqueo de fila: 20 compras simultáneas por la última unidad venden exactamente 1 (`ConcurrentCheckoutTest`, PostgreSQL).
- **Riesgos aceptados:**
  - El registro de clientes informa si un correo ya tiene cuenta, para que la persona sepa que debe ingresar o recuperar su contraseña. El ingreso y la recuperación no lo revelan. Se mitiga con el límite de 10 registros por hora por conexión.
  - Las direcciones de pago de la tienda no usan una política de scripts con nonces (ver A05).

## A05 — Configuración

- **Cabeceras (Fase 13):**
  - API: `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, `X-Frame-Options: DENY`.
  - Panel: `frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'`, `X-Frame-Options: SAMEORIGIN`, `Cache-Control: no-store`.
  - Ambos: `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (cámara, micrófono, ubicación y pago desactivados), `Cross-Origin-Opener-Policy: same-origin`, sin `X-Powered-By`.
  - Tienda: las mismas, más `frame-src` limitado a YouTube sin cookies y Vimeo. **Decisión:** no se exige `script-src` con nonces porque obligaría a generar todas las páginas en cada visita (sin caché) y Next.js necesita scripts en línea; el riesgo se cubre con React y la limpieza de HTML descrita en A03. Tampoco `form-action`, porque el pago con Webpay envía un formulario a Transbank que luego redirige al banco.
  - Pruebas: `SecurityHeadersTest`.
- `APP_DEBUG=false` en la plantilla de producción; los errores de la API no muestran rutas ni consultas (`SecurityHeadersTest::test_errors_do_not_leak_details_in_production`).
- La portada de Laravel (en inglés y con la versión) se reemplazó por una redirección a la tienda.
- Nginx: `client_max_body_size 25M`, archivos ocultos bloqueados, `storage/` con `default-src 'none'` para que una imagen subida no ejecute código.
- `SESSION_DOMAIN` vacío en producción: la cookie del panel ya no se comparte con la tienda.

## A06 — Componentes

- `composer audit`: 101 avisos en 27 paquetes antes de la fase, **0 después** (Laravel 13.49, Filament 5.12, Livewire 4.4).
- `npm audit`: 2 avisos (PostCSS dentro de Next.js) antes, **0 después** (Next.js 15.5.31 y PostCSS forzado a 8.5.23 o superior).
- Recomendación de operación: correr `composer audit` y `npm audit` antes de cada versión (sección 7.3 de la guía).

## A07 — Autenticación

- **Verificación en dos pasos (Fase 13):** app de autenticación (TOTP, 6 dígitos) con 8 códigos de recuperación. Obligatoria para quien puede ver finanzas o informes, confirmar pagos, reembolsar, cambiar la configuración o administrar usuarios y roles; opcional para el resto. Un código no sirve dos veces. Restablecimiento por un administrador, con auditoría. Pruebas: `AdminMfaTest`.
- Panel: 5 intentos de ingreso por minuto; contraseñas de 12 caracteres o más con letras y números; al cambiar la contraseña se cierran las otras sesiones; sesión de 2 horas sin actividad.
- Tienda: 5 intentos por correo y conexión por minuto, **más 20 por hora por cuenta sin importar la conexión** (Fase 13, contra ataques repartidos); respuesta en el mismo tiempo exista o no la cuenta (Fase 13); 5 intentos de contraseña actual al cambiarla; 10 registros por hora por conexión; recuperación sin revelar cuentas; al recuperar la contraseña se cierran todas las sesiones. La IP real del visitante solo se acepta si viene del servidor de la tienda con la clave compartida. Pruebas: `StorefrontApiSecurityTest`, `CustomerAccountTest`.

## A08 — Integridad

- El pago se confirma consultando a la pasarela desde el servidor, nunca por lo que diga el navegador. Las versiones de contenido son inmutables (bloqueadas en la base de datos).
- Dependencias con versiones fijadas (`composer.lock`, `package-lock.json`); imágenes Docker construidas desde el código, sin scripts externos.
- La importación de catálogo valida cada fila y nunca ejecuta contenido; las imágenes subidas se vuelven a codificar.

## A09 — Registro y monitoreo

- Auditoría de cada cambio en el panel (antes/después, usuario, IP y navegador), cambios de estado de pedidos, pagos y reembolsos, y bitácora de llamadas a pasarelas sin datos de tarjeta.
- **Fase 13:** ingresos, salidas e intentos fallidos al panel (con el correo intentado, nunca la contraseña), y restablecimientos de la verificación en dos pasos. Prueba: `AdminMfaTest::test_failed_logins_are_audited`.
- El tablero avisa si el worker o el scheduler dejan de reportar actividad (`/api/health/ready`).
- **Fase 14:** monitoreo cada 5 minutos (`flux:monitorear`) de procesos, respaldos, disco, cola y tareas fallidas, con aviso por correo a los usuarios con permiso de sistema. Pruebas: `tests/Feature/System/MonitorTest.php`.

## A10 — SSRF

- El servidor solo llama a direcciones fijas (Transbank) o configuradas por un usuario con permiso de configuración y verificación en dos pasos: la dirección del proveedor de IA compatible con OpenAI y la URL interna de la tienda (`.env`). **Riesgo aceptado:** un administrador podría apuntar la IA a un servicio interno; es una acción de alguien que ya controla el servidor y queda en Auditoría.
- Las imágenes del catálogo se suben, no se descargan desde URLs. La generación de PDF tiene desactivada la descarga de recursos remotos.

## Escaneo dinámico con OWASP ZAP (Fase 14)

En cada cambio del código, GitHub Actions instala la tienda de producción (Docker, igual que en la sección 6 de la guía), carga el catálogo de demostración y ejecuta el **escaneo pasivo de OWASP ZAP** (`zap-baseline.py`, imagen `ghcr.io/zaproxy/zaproxy:stable`) contra tres objetivos: la tienda (puerto 3000, unas 3.000 direcciones recorridas), el ingreso al panel y la API. Los informes completos (HTML, JSON y Markdown) quedan como artefacto del job *Prueba de carga y escaneo OWASP ZAP*.

**Resultado: 0 fallas.** El primer escaneo (29-12-2026) encontró estos puntos, corregidos en la misma fase:

| Hallazgo | Corrección | Prueba |
| --- | --- | --- |
| La API respondía `Access-Control-Allow-Origin: *` (cualquier sitio podía leerla desde el navegador) | CORS solo para el origen de la tienda (`config/cors.php`); el navegador nunca llama a la API directamente | `SecurityHeadersTest::test_api_only_allows_cross_origin_requests_from_the_store` |
| Nginx mostraba su versión, con vulnerabilidades conocidas | `server_tokens off` y Nginx 1.30 | Escaneo ZAP |
| La raíz del backend devolvía la página 403 de Nginx | Todo lo que no es un archivo lo atiende Laravel, que redirige a la tienda | Escaneo ZAP |

**Avisos que quedan, revisados y aceptados:**

| Aviso de ZAP | Por qué se acepta |
| --- | --- |
| CSP sin `default-src` ni `script-src` (10055) | Next.js y Filament usan scripts en línea; una CSP estricta exige nonces en cada página. La CSP actual bloquea lo más importante: incrustar la tienda o el panel en otro sitio (`frame-ancestors`), `object-src` y `base-uri`. Se revisará en una versión futura. |
| Falta `Cross-Origin-Embedder-Policy` (90004) | Activarla bloquearía los videos de YouTube y Vimeo de las páginas. `Cross-Origin-Opener-Policy` sí está. |
| Cookie sin `HttpOnly` en el panel (10010) | Es la cookie `XSRF-TOKEN`, que el panel debe leer desde JavaScript para protegerse de CSRF. La cookie de sesión sí es `HttpOnly`. |
| Atributo HTML controlado por el usuario (10031) | El orden (`?sort=newest`) se muestra en el selector; React escapa el valor y solo se aceptan los órdenes conocidos. |
| Redirección 308 sin `Content-Type` (10019), contenido no almacenable (10049), "redirección grande" (10044), aplicación moderna (10109), respuesta de sesión (10112) | Informativos: no son fallas. |

**Pendiente (requiere el servidor real):** repetir el escaneo contra el dominio con HTTPS cuando la tienda esté instalada en la VPS, para revisar el certificado y HSTS en vivo. El comando está en la guía de rendimiento.
