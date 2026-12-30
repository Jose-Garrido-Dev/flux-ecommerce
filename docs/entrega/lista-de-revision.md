# Lista de revisión antes de entregar una tienda

Recórrela completa en cada tienda nueva (sección 12 de la guía de instalación) y guarda una copia marcada junto a los datos del cliente. **No entregues hasta que todo esté marcado.** Si un punto no aplica (por ejemplo, el cliente no usa Webpay todavía), anota por qué.

Tienda: ______________________   Versión: ________   Fecha: ___________   Revisó: ______________

## Servidor y seguridad

- [ ] `https://www.dominio.cl` y `https://api.dominio.cl/admin` abren con candado; `http://` y el dominio sin `www` redirigen.
- [ ] `curl -s https://api.dominio.cl/api/health/ready` responde `ok` (worker y scheduler vivos).
- [ ] `.env` y `backend/.env` tienen permisos 600 y no queda ningún `CAMBIAR`: `grep CAMBIAR .env backend/.env` no muestra nada.
- [ ] `APP_DEBUG=false` y `APP_ENV=production` en `backend/.env`.
- [ ] Copia privada de `.env` y `backend/.env` guardada fuera del servidor (gestor de contraseñas).
- [ ] SSH solo con llaves; firewall con 22, 80 y 443 (sección 6.2). Los puertos 3000, 8000 y 5432 no responden desde fuera del servidor.
- [ ] Toda cuenta con permisos de finanzas, pagos, configuración o usuarios tiene la verificación en dos pasos activa.

## Respaldos y monitoreo

- [ ] El cron del respaldo diario y del monitoreo están en `crontab -l`.
- [ ] Hay al menos un respaldo en `backups/` y `flux:monitorear --sin-correo` (sección 7.5) no muestra problemas.
- [ ] Los respaldos se copian fuera del servidor (anota dónde): ______________________
- [ ] `FLUX_ALERT_EMAIL` apunta al correo de soporte y llegó un correo de prueba (sección 7.5).

## Marca y contenido

- [ ] Logo en la tienda (modo claro y oscuro), en el panel y en un correo de prueba; ícono en la pestaña del navegador.
- [ ] Datos del negocio completos: razón social, RUT, giro, dirección, teléfono, correo de contacto.
- [ ] Tema elegido; el texto se lee bien en la portada, la ficha de producto y el checkout, en el teléfono y en el computador.
- [ ] Páginas legales con el texto del cliente: términos, privacidad, cambios y devoluciones.
- [ ] Menús del encabezado y el pie sin enlaces rotos.
- [ ] No quedan textos de ejemplo ("Mi Tienda", "Lorem", datos de prueba) en ninguna página.

## Venta de punta a punta

- [ ] Compra de prueba con transferencia: llega el correo al comprador, el pedido aparece en el panel y se puede confirmar el pago.
- [ ] Si hay Webpay: compra real de bajo monto, el pedido queda pagado y la anulación se refleja en el panel.
- [ ] El costo de despacho se calcula bien para al menos dos comunas de zonas distintas, y el retiro en tienda funciona si aplica.
- [ ] El comprador recibe los correos de confirmación, despacho y entrega (revisa también la carpeta de spam).
- [ ] La recuperación de contraseña de un comprador funciona.
- [ ] El dominio tiene SPF, DKIM y DMARC (sección 8.1).

## Catálogo

- [ ] Productos importados; revisa 3 o 4 al azar: precio con IVA, stock, variantes, imágenes y descripción.
- [ ] La búsqueda encuentra productos por nombre y SKU.
- [ ] Categorías y marcas visibles en el menú de la tienda.

## Cuentas y entrega

- [ ] El dueño tiene su cuenta como **Administrador de tienda** y entró al menos una vez.
- [ ] Cada persona del equipo del cliente tiene su propia cuenta con el rol que corresponde.
- [ ] La cuenta técnica (Superadministrador) queda solo para soporte.
- [ ] El cliente recibió la [guía del dueño](guia-del-dueno.md) con la tabla de direcciones y soporte completa.
- [ ] La tienda quedó anotada en la planilla de clientes con su versión y fecha (VERSIONES.md, sección 6).
- [ ] Integraciones marcadas **No verificada** en el panel (couriers, otras pasarelas, IA) explicadas al cliente: no se usan hasta probarlas con sus credenciales.
