# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y versionado semántico.

## [Sin publicar]

### Rediseño visual de la tienda

- **Tema nuevo por defecto, "Estudio":** pensado para cualquier rubro. Blanco y negro con cuatro colores vivos, títulos anchos (tipografía Mona Sans, alojada en el servidor) y rojo ladrillo solo para ofertas. Todos los temas traen sus cuatro colores vivos. Las tiendas que seguían con Lapislázuli sin ajustes pasan a Estudio al ejecutar `db:seed`; Lapislázuli sigue disponible en *Contenido → Temas*.
- **Bloque nuevo "Portada animada"** en el constructor de páginas: hasta 6 diapositivas a todo color con un producto grande (foto normal o producto sin fondo). El color cambia y el producto entra girando; se puede pausar, deslizar con el dedo y respeta la opción de movimiento reducido. Sin una portada armada, la tienda la arma sola con los productos destacados.
- **Portada:** mosaico de categorías a color que siempre calza, cinta en movimiento, banners que se abren al bajar y apariciones al hacer scroll. En el celular, las categorías se deslizan de lado.
- **Bloque nuevo "Compra el conjunto":** foto de una tenida, un escritorio o una mesa con los productos que aparecen en ella.
- **Ficha de producto:** galería grande, colores con foto en vez de círculos, solo las fotos del color elegido (si están asociadas a una variante) y foto ampliada a pantalla completa. Si la talla por defecto está agotada, parte en la primera con stock.
- **Catálogo y categorías:** encabezado a color con la foto de la categoría y tarjetas más limpias, con botón al pasar el mouse.
- **Catálogo de demostración con fotografías reales** (`flux:demo`): 28 productos de ocho rubros (tecnología, bolsos, calzado, hogar, cocina, deporte, viaje y mascotas) y una portada de ejemplo editable. Fotos con licencia CC BY 4.0 (`backend/database/demo/LICENCIA-IMAGENES.md`). Reemplaza los dibujos generados por código (`infra/demo-art`).

### Preparación comercial (Fase 15)

- **Instalador guiado** `infra/scripts/instalar.sh`: revisa el servidor (Docker, disco, memoria, puertos), pregunta el nombre de la tienda, los dominios, el primer usuario y el correo SMTP, crea `.env` y `backend/.env` con claves al azar, construye, despliega, carga los datos base y deja anotados los pasos que faltan (Caddyfile y cron con los dominios del cliente). También funciona sin preguntas (`--si`) y se niega a instalar encima de una tienda existente. GitHub Actions instala con él en cada cambio del código.
- **Comando `flux:instalar`** (nombre y correo de contacto de la tienda; no pisa lo que ya se cambió en el panel) y `flux:admin --rol=store-admin` para crear la cuenta del dueño; la contraseña puede llegar por `FLUX_ADMIN_PASSWORD` para no dejarla en el historial de la terminal.
- **Marca de cada cliente desde el panel:** nueva pantalla *Configuración → Marca* con logo, logo para modo oscuro, ícono y color del panel. El logo aparece en el encabezado de la tienda y en sus datos para buscadores, en el panel y en los correos; el ícono, en la pestaña del navegador. La API de la tienda entrega la marca en `GET /store` (`brand`).
- **Versiones:** archivo `VERSION` (visible abajo del menú del panel). `deploy.sh` muestra de qué versión a cuál actualiza, se detiene si la versión es anterior a la instalada o si cambia el número mayor sin confirmar, y avisa si se editó el código del núcleo en el servidor. Nuevo `infra/scripts/publicar-version.sh` para publicar una versión con su etiqueta. Política en `docs/VERSIONES.md`.
- **Personalización fuera del núcleo:** el código de un cliente va en `custom/backend/src/` (espacio de nombres `Custom\`) y se carga solo si existe `Custom\CustomServiceProvider`. Guía en `docs/PERSONALIZACION.md`.
- **Documentación de entrega:** sección 12 de la guía de instalación (tienda nueva en menos de un día, paso a paso), guía para el dueño de la tienda y lista de revisión antes de entregar (`docs/entrega/`).
- **Corregido:** la guía de instalación pedía `FLUX_VERSION=0.1.0 ./infra/scripts/deploy.sh`, pero `deploy.sh` reemplazaba ese valor con el de `.env`; ahora la versión sale del archivo `VERSION`.

### Despliegue, respaldos y monitoreo (Fase 14)

- **Respaldo completo:** `backup.sh` ahora incluye `.env` y `backend/.env` (con la `APP_KEY`, sin la cual las claves de pasarelas, couriers, IA y la verificación en dos pasos no se pueden leer), comprueba que la base se pueda leer y deja la carpeta `backups/` solo para el dueño.
- **Restauración probada en un servidor limpio** en cada cambio del código (GitHub Actions): instala, respalda, borra todo, restaura en una copia nueva y comprueba cuentas, claves cifradas, catálogo e imágenes. `restore.sh` agrega `--si` y `--con-configuracion` y avisa si la `APP_KEY` no coincide.
- **Actualizaciones sin cortes:** `deploy.sh` levanta el backend y la tienda nuevos junto a los antiguos y apaga los antiguos cuando los nuevos están sanos. Nginx ahora atiende también la tienda (puerto 3000) y reintenta en el otro contenedor. Probado con tráfico continuo durante la actualización.
- **Monitoreo sin servicios externos:** `flux:monitorear` (cada 5 minutos) revisa worker, scheduler, respaldos, disco, cola y tareas fallidas; avisa en el escritorio y por correo a los usuarios con permiso de sistema y a `FLUX_ALERT_EMAIL`, sin repetir el aviso más de una vez cada 6 horas.
- **Prueba de carga** con k6 y **escaneo OWASP ZAP** en cada cambio del código. Resultados en `docs/rendimiento/prueba-de-carga.md` y `docs/seguridad/revision-owasp.md`.
- **Más rápido bajo carga:** PHP-FPM atiende 12 consultas a la vez (la imagen traía 5; ajustable con `PHP_FPM_MAX_CHILDREN`), caché de rutas de PHP más grande y las cachés de Laravel se generan al arrancar cada contenedor.
- **Corregido:** la tienda no podía guardar en disco las páginas regeneradas ni las imágenes optimizadas (`.next/cache` sin permiso de escritura), así que las volvía a generar en cada visita.
- **Corregido (OWASP ZAP):** la API aceptaba consultas desde cualquier sitio (CORS `*`); ahora solo desde la tienda. Nginx ya no muestra su versión y se actualizó a 1.30. La raíz del backend devolvía 403 de Nginx en vez de redirigir a la tienda.
- **Corregido:** las imágenes de Docker copiaban los `.env` locales y las dependencias del equipo donde se construían. Nuevo `.dockerignore`.

### Seguridad (Fase 13)

- **Corregido:** un *Administrador de tienda* podía darse a sí mismo o a otro el rol de Superadministrador, y cambiar la contraseña o el correo de un Superadministrador. Ahora solo un Superadministrador puede hacerlo, y nadie cambia sus propios roles ni su estado.
- **Corregido:** un nombre de cliente o de producto que empezara con `=` se convertía en fórmula al abrir informes y exportaciones en Excel. Ahora se guarda siempre como texto.
- **Verificación en dos pasos** con app de autenticación y 8 códigos de recuperación, obligatoria para roles con finanzas, pagos, configuración o usuarios (`FLUX_ADMIN_MFA`). Página *Mi perfil* para activarla, y **Restablecer dos pasos** en Usuarios.
- Ingresos, salidas e intentos fallidos al panel en Auditoría; *Último ingreso* de los usuarios ahora se actualiza.
- Contraseñas del panel de 12 caracteres con letras y números. Sesión cifrada, solo por HTTPS, y cookie del panel ya no compartida con la tienda.
- Tienda: límite de 20 intentos de ingreso por hora por cuenta (además del de 5 por conexión), respuesta igual exista o no la cuenta, límite de 10 registros por hora por conexión y de 5 intentos al cambiar la contraseña.
- Cabeceras de seguridad en el backend y la tienda (Content-Security-Policy, HSTS, Permissions-Policy, Cross-Origin-Opener-Policy). La dirección raíz del backend ya no muestra la página de Laravel.
- Dependencias actualizadas: Laravel 13.49, Filament 5.12, Next.js 15.5.31. `composer audit` y `npm audit` sin avisos.
- Manual de uso en todas las pantallas del panel, con una prueba que lo exige. Revisión OWASP en `docs/seguridad/revision-owasp.md`.

### Corregido

- El avatar de los usuarios del panel se pedía a un servicio externo (ui-avatars.com), que recibía el nombre de cada usuario. Ahora se genera en el servidor con las iniciales.
- En Auditoría, "Suscriptor del newsletter" pasa a "Suscriptor del boletín".

- El error 409 del checkout (precio o carrito cambiado) devolvía el costo de los productos en el resumen del carrito. Ya no se incluye.
- Contrato de la API: 9 descripciones con comas rompían el YAML.

- El resumen de errores que Laravel agrega a las respuestas de la API salía en inglés ("(and 10 more errors)"). Ahora dice "(y 10 errores más)".
- Textos en inglés que se veían en el panel:
  - La etiqueta "Attribute values" en la pestaña Especificaciones.
  - Los nombres de modelos, acciones y resultados en Auditoría.
  - Los nombres internos de los roles en Usuarios.
  - "Dashboard" y "Open Graph".
- Correos del sistema y páginas de error de Laravel traducidos (`lang/es.json`).
- Revisiones automáticas para que no vuelva a aparecer texto en inglés en el panel, la tienda ni los correos (sección 10.1 de la guía).

### Agregado

- Fase 12 (inteligencia artificial), apagada por defecto:
  - **Inteligencia → Configuración de IA**: Claude (SDK oficial de Anthropic) o cualquier servicio compatible con OpenAI, incluido un Ollama propio en el servidor. Clave cifrada, **Probar conexión**, funciones por separado, consultas permitidas al asistente, fuentes de conocimiento, límites y días de retención.
  - Presupuesto mensual en pesos con precios por millón de tokens y valor del dólar configurables; al alcanzarlo la IA se detiene. Límites por visitante, conversación y usuario del panel.
  - **Centro de IA**, **Historial de IA** (sin textos ni datos personales, 13 meses) y **Conversaciones del asistente** con derivación a una persona.
  - Asistente de compradores en la tienda con 10 consultas de solo lectura; nunca crea ni cambia pedidos, pagos, precios, stock ni descuentos. El contenido de los productos se trata como dato.
  - **Sugerir con IA** en descripciones, resúmenes, metatítulos y metadescripciones de productos, categorías y blog, y *Proponer estructura* del blog, con comparación antes/después. **Sugerencias de IA** para revisar, aplicar o descartar.
  - **Análisis comercial** (baja rotación, demanda, inventario, compras conjuntas, candidatos a promoción) y **Revisión SEO**, calculados sin IA, con lectura opcional de la IA sobre cifras agregadas.
  - Tarea nocturna `ai:purge` y variable `FLUX_AI_TIMEOUT`.
  - Manuales del panel: Centro de IA, Configuración de IA, Sugerencias de IA, Conversaciones del asistente, Análisis comercial y Revisión SEO.

- Fase 11 (finanzas y reportes):
  - **Inicio → Tablero** completo: ingresos de hoy, ayer, la semana, el mes y el año con variación; indicadores del período comparados con el anterior y definición de cada uno; pedidos por estado, agotados, bajo stock y carritos abandonados identificables; gráficos de ventas, categorías, medios de pago, métodos de envío, estados, regiones y clientes; 10 productos más y menos vendidos; embudo de compra desde el carrito; alertas accionables con enlace; actividad reciente.
  - Período (hoy, ayer, 7 y 30 días, mes actual y anterior, año, rango personalizado) en hora de Chile. Solo cuentan los pedidos con pago confirmado.
  - **Personalizar** el tablero por usuario (secciones, orden, indicadores favoritos y período inicial) y **Exportar resumen** en CSV.
  - **Inteligencia → Panel financiero**: ventas brutas, reembolsos, IVA, ventas netas, costo de productos y despachos, margen bruto, comisiones, embalaje, otros costos y utilidad comercial estimada, con avisos cuando faltan costos.
  - **Inteligencia → Costos operativos** y **Comisiones y embalaje**.
  - **Inteligencia → Informes**: ventas por período, categoría, producto y marca; márgenes; costos; IVA; reembolsos; conciliación de pagos; inventario valorizado. Vista previa y exportación a Excel, CSV o PDF en segundo plano, generada en el servidor (OpenSpout y Dompdf). Solo quien pide el informe lo descarga; exportaciones y descargas quedan en auditoría.
  - El margen y las finanzas solo los ve quien tiene permiso de Finanzas.
  - Interfaz preparada para un emisor de documentos tributarios (sin implementación: la tienda no emite boletas ni facturas).
  - Manuales: Tablero, Panel financiero, Costos operativos, Comisiones y embalaje, e Informes.

- Fase 10 (marketing, cupones y SEO):
  - **Marketing → Cupones**: porcentaje (con tope), monto fijo o envío gratis; vigencia, compra mínima, usos totales y por cliente, solo primera compra, productos, categorías y marcas incluidos o excluidos.
  - **Marketing → Promociones**: descuentos automáticos por monto, por colección, por cantidad y "lleva X, paga menos", con prioridad y combinación.
  - El descuento se reparte por producto: el IVA se calcula sobre lo pagado y una devolución reembolsa lo que el cliente realmente pagó. El cupón se vuelve a revisar con bloqueo al pagar.
  - Tienda: campo de cupón en el carrito y en el pago, filas de descuento, envío gratis tachado y descuentos en el detalle del pedido.
  - **Marketing → Boletín** con doble confirmación (formulario en el pie, casilla al comprar y en Mi cuenta), consentimiento registrado, baja por enlace y en un clic, y exportación CSV.
  - **Marketing → Campañas** (audiencia, prueba, programación, envío en lotes, cancelación, reintento, clics) y **Automatizaciones** (bienvenida, carrito abandonado, después de la compra). Nueva plantilla editable *Confirmar suscripción*.
  - **Marketing → WhatsApp**: botón flotante con enlace wa.me.
  - **Contenido → Blog** (`/blog`, categorías, programación, Article) y **SEO y redirecciones** (301/302, automáticas al cambiar una URL).
  - `/sitemap.xml`, `/robots.txt` y datos estructurados Organization.
  - API 0.11.0: `/cart/coupon`, `/newsletter*`, `/blog/posts*`, `/seo/*`; `/store` agrega `whatsapp`.
  - Manuales: Cupones, Promociones, Boletín, Campañas, Automatizaciones, WhatsApp, Blog y Redirecciones.
- Fase 9 (contenido y personalización):
  - **Contenido → Páginas**: portada, páginas de campaña e institucionales armadas con bloques, sin código. 12 tipos de bloque, validados con el mismo esquema en Laravel y en la tienda (`backend/resources/cms/blocks.json`, copia en `storefront/src/lib/cms-blocks.json`; una prueba revisa que sean iguales).
  - Versiones: cada guardado crea una versión que no se puede modificar. Restaurar copia una versión anterior como nueva; también se puede publicar una versión anterior directamente.
  - Vista previa del borrador en la tienda (`/vista-previa/...`) con enlace firmado que vence en 2 horas, sin caché y fuera de los buscadores.
  - **Crear portada editable** a partir de la portada fija. Sin portada publicada la tienda sigue mostrando la fija.
  - **Contenido → Menús**: menú del encabezado (con submenú) y del pie. Vacíos, la tienda usa las categorías.
  - **Contenido → Biblioteca**: imágenes con carpetas, texto alternativo, subida múltiple y *Dónde se usa*. No se puede eliminar una imagen en uso.
  - **Contenido → Temas**: 7 temas con modo oscuro y ajuste de colores con revisión de contraste.
  - La tienda refresca su caché al publicar páginas, menús o temas (aviso en cola a `/api/revalidate`). Nueva variable `FLUX_STOREFRONT_INTERNAL_URL`.
  - API: `GET /menus`, `GET /pages/{slug}`, `GET /preview/{token}`; `/home` agrega `page` y `/store` agrega `theme`.
  - Manuales: Páginas, Menús, Biblioteca y Temas.
- Fase 8 (pedidos, devoluciones y correos):
  - Reglas de estado del pedido en un solo lugar: cada cambio prohibido responde 422 con el motivo en español (por ejemplo, completar sin entregar o cancelar un pedido pagado sin reembolso).
  - El cliente puede cancelar su pedido mientras no lo pague, desde *Mi cuenta* o el enlace del correo, y recibe un correo con el motivo. La cancelación desde el panel, y la automática por plazo vencido, también envían ese correo.
  - Ficha del pedido: **Agregar nota** (interna o visible para el cliente), **Registrar devolución**, y secciones *Devoluciones* y *Correos*.
  - Devoluciones y cambios (*Ventas → Devoluciones*):
    - El cliente las pide desde la tienda dentro del plazo (10 días desde la entrega por defecto), eligiendo productos, cantidades, motivo y si quiere el dinero o un cambio.
    - La tienda revisa, aprueba con instrucciones o rechaza con motivo, registra la recepción con la condición de cada producto (lo dañado no vuelve al stock) y resuelve con reembolso ligado a la devolución o con el cambio enviado.
    - Respaldos (fotos o documentos) en el disco del servidor.
    - Correos en cada paso y aviso a la tienda.
    - Configuración en *Configuración → Devoluciones*.
  - Correos (*Correos → Plantillas* y *Correos → Historial*):
    - 16 plantillas con asunto, título y texto inicial editables. Las variables se escapan.
    - Vista previa, envío de prueba, volver al texto original y desactivar los correos opcionales.
    - Historial de cada envío con estado, intentos y error; 3 intentos (ahora, al minuto y a los 5 minutos) y botón **Reenviar**.
  - API 0.9.0:
    - `POST /orders/{token}/cancel`, `POST /orders/{token}/returns`, `POST /orders/{token}/returns/{uuid}/cancel` y sus equivalentes en `/me/orders/{uuid}`.
    - Nuevos campos en el pedido: `can_cancel`, `returns`, `return_policy`, e `id` y `returnable_quantity` en cada ítem.
  - Manuales: devoluciones y correos; pedidos actualizado.
- Fase 7 (envíos y seguimiento):
  - Motor de tarifas: zonas de envío (regiones completas, comunas sueltas, comunas excluidas y prioridad), tarifas por zona y rango de peso (límites incluidos), peso volumétrico por factor, peso máximo, cadena de frío, envío gratis desde un monto y retiro en tienda con dirección, horario e instrucciones.
  - El checkout cotiza con la comuna y el peso del carrito; al pagar, el servidor vuelve a calcular y guarda zona, courier y peso cobrado en el pedido.
  - *Logística → Simulador de tarifas*: muestra todos los métodos para un destino y un paquete, con precio o el motivo por el que no se ofrecen.
  - Despachos: totales o parciales desde el pedido, estados con transiciones controladas, número y enlace de seguimiento, correos al cliente (despachado, listo para retiro, entregado, retirado). El pedido pasa a *Completado* cuando todo se entrega.
  - Página pública `/seguimiento/<enlace>` y seguimiento en el pedido del cliente, sin nombres ni dirección.
  - Incidencias de despacho con responsable y solución (*Logística → Incidencias*).
  - *Logística → Couriers* (Chilexpress, Starken, Blue Express) en modo manual. La conexión por API queda **No verificada** hasta contar con credenciales de prueba.
  - API 0.8.0: `GET /shipments/{token}`, parámetro `commune` en `/checkout/options` y despachos en el pedido.
  - Manuales: zonas de envío, couriers, despachos, incidencias y simulador; métodos de envío y pedidos actualizados.
- Fase 6 (pagos con Webpay Plus):
  - Contrato común para pasarelas de pago y Webpay Plus (API REST v1.2 de Transbank).
  - El pago se confirma siempre con Transbank desde el servidor, comparando monto y orden de compra. Volver dos veces de Webpay o recargar no cobra ni descuenta stock dos veces.
  - Si el pago es rechazado o anulado, el cliente puede intentarlo de nuevo desde la página del pedido (cada intento usa una orden de compra nueva). El stock queda reservado 30 minutos por intento.
  - Conciliación automática cada minuto de pagos sin regreso del cliente, y botón *Consultar en Webpay* en el pedido.
  - Reembolsos totales y parciales desde el panel (Webpay y transferencia), con devolución de stock opcional en el reembolso total y correo al cliente.
  - *Configuración → Pagos*: ambiente, credenciales cifradas, credenciales de prueba y **Probar conexión**. Webpay solo aparece en el checkout después de una prueba real exitosa. Comando `payments:verify`.
  - Bitácora inmutable de cada llamada a la pasarela (sin número de tarjeta ni llaves).
  - Prueba real automática contra el ambiente de integración de Transbank en GitHub Actions, con evidencia.
  - API 0.7.0: `POST /orders/{token}/pay`, campos del pago en el pedido y retorno `/api/pagos/{pasarela}/retorno`.

- Fase 5 (carrito, cuentas y checkout con transferencia):
  - Carrito de invitado y de cliente. Al ingresar, el carrito de invitado se une al de la cuenta. El navegador solo envía SKU y cantidad: los precios los calcula siempre el servidor, y el carrito avisa si un precio cambió o si un producto ya no está disponible.
  - Checkout en una página: contacto, dirección, despacho, pago, boleta o factura y comentarios. El total que ve el cliente solo sirve para avisarle si algo cambió; el pedido se cobra con el total recalculado. Una clave de idempotencia evita pedidos duplicados al reintentar.
  - Pago por transferencia bancaria: el stock se reserva por el plazo configurado (48 horas por defecto) y el pedido sin pagar se anula solo. La confirmación del pago en el panel descuenta el stock y avisa al cliente.
  - Página del pedido con los datos de la transferencia y enlace privado de seguimiento (sin sesión no muestra la dirección completa).
  - Mi cuenta: registro, ingreso, confirmación de correo, recuperación de contraseña, datos personales, libreta de direcciones y pedidos.
  - Panel: *Ventas → Pedidos* (confirmar pago, anular), *Clientes* (bloquear y desbloquear), *Logística → Métodos de envío* y *Configuración → Pagos*, con sus manuales.
  - Correos: pedido recibido, pago confirmado, pedido nuevo para la tienda, confirmación de correo y recuperación de contraseña. Los correos muestran el nombre de la tienda en vez de "Laravel".
  - Comando `geo:import-communes` para cargar las comunas desde el listado oficial CUT.
  - Seguridad: los tokens del carrito y de la sesión viven en cookies httpOnly del dominio de la tienda; el navegador no los ve.
  - API 0.6.0: carrito, checkout, seguimiento, cuentas, Mi cuenta y regiones.

- Fase 4 (inventario y bodegas):
  - Bodegas con dirección, región, comuna, responsable, prioridad y bodega principal. Viene creada la *Bodega principal*.
  - Existencias por producto, variante y bodega: físico, reservado, disponible, mínimo y estado. Filtros por bodega, estado y control de stock.
  - Movimientos: entrada por compra, entrada manual, devolución, salida manual, merma, ajustes, ventas, transferencias, reservas y liberaciones. Cada uno guarda antes, después, motivo, referencia, usuario y fecha. No se editan ni se borran (la base de datos lo impide): se corrigen con **Revertir**, que crea un contramovimiento.
  - Conteo físico: se escribe lo contado y la diferencia queda como ajuste.
  - Transferencias entre bodegas en una sola operación.
  - Reservas de stock con duración configurable. El programador de tareas libera las vencidas cada minuto. Un aviso de pago repetido no descuenta dos veces.
  - Control de concurrencia: 20 compras simultáneas por la última unidad venden exactamente una (prueba en PostgreSQL).
  - Alertas: sin stock, stock bajo, reservas vencidas sin liberar, sin movimientos en 90 días, diferencias de inventario, mayor rotación y sobreventa permitida. Se ven en el inicio del panel y en Existencias.
  - Productos: pestaña *Inventario* (controlar stock, sobreventa, stock mínimo, stock inicial y stock por bodega), columna *Stock* y filtro *Disponibilidad*. Botón *Inventario* en cada variante.
  - Configuración → Inventario: duración de la reserva y valores por defecto para productos nuevos.
  - Importación y exportación con las columnas `stock`, `stock_minimo` y `controlar_stock`.
  - Tienda: "Disponible", "¡Quedan N unidades!", "Agotado por ahora" o "Disponible por encargo" en la ficha, variantes agotadas tachadas, sello "Agotado" en las tarjetas y filtro "Solo productos disponibles".
  - API 0.5.0: filtro `in_stock`, campo `in_stock` en las tarjetas y objeto `stock` en cada variante.
  - Rol *Inventario* con acceso a estas pantallas. Manuales de bodegas, existencias, movimientos, transferencias, reservas y configuración.

- Fase 3 (catálogo en el panel):
  - Productos: formulario con pestañas (General, Precios con margen, Especificaciones, Envío, SEO con vista previa de Google), variantes, imágenes y productos relacionados.
  - Acciones sobre productos: duplicar, publicar, despublicar y archivar, individuales o masivas. Un producto con pedidos no se puede eliminar.
  - Búsqueda por nombre, SKU o código de barras, con filtros por estado, marca, categoría, precio, destacados, variantes y productos sin imágenes.
  - Generador de combinaciones de variantes, cambio masivo de precio (monto fijo o porcentaje) y elección de la variante principal.
  - Subida de varias imágenes a la vez: se valida el tipo real del archivo, se corrige la orientación, se reducen a 2400 px y se genera una miniatura. Se ordenan arrastrando y se puede elegir la principal y asociarlas a una variante.
  - Panel de categorías (árbol, orden, banner, SEO, mover productos), marcas (logo, banner, SEO, archivado) y atributos (6 tipos, valores con color o imagen).
  - Importación de CSV/Excel (Catálogo → Importar productos):
    - Plantilla con instrucciones, mapeo de columnas, análisis previo sin escribir nada y vista previa.
    - Errores por fila, con detección de SKU y códigos de barras repetidos.
    - Modos crear, actualizar o ambos. Crea marcas, categorías y opciones que falten.
    - Procesa en segundo plano mostrando el avance y entrega un informe descargable.
  - Exportación a CSV o Excel con el mismo formato de la importación.
  - Manuales de uso de productos, categorías, marcas, atributos e importación.
  - API: la ficha usa el título, la descripción y la URL canónica de SEO definidos en el panel. Los productos relacionados elegidos a mano van primero.

- Fase 2 (design system y tienda base):
  - Esquema del catálogo: multimedia, clases de impuesto (IVA 19% y exento), marcas, categorías en árbol, atributos, productos, variantes, precios con ofertas programadas.
  - API pública del catálogo: listado con filtros facetados, orden, rango de precio y búsqueda; ficha de producto; categorías; marcas; portada. Errores en formato `application/problem+json`.
  - Tienda: design system con tokens y tema Minimalista, encabezado con menú de categorías, portada, catálogo, categoría, marca, búsqueda y ficha con galería y selector de variantes. Datos estructurados de producto y migas de pan.
  - Imágenes del catálogo servidas desde el propio servidor y optimizadas por Next.js (sin S3 ni CDN).
  - Comando `flux:demo` con catálogo de demostración, solo para desarrollo.
  - CI: el job de desarrollo carga el catálogo de demostración y verifica páginas e imágenes.
  - Rediseño visual de la tienda (tema "Lapislázuli"): portada con hero animado y productos reales con parallax, mosaico de categorías, carrusel de destacados, bloque de ofertas con cuenta regresiva, cintas en movimiento, barra de anuncios, menú desplegable con imagen, ficha con zoom y barra fija en móvil, pie de página nuevo. Tipografía Bricolage Grotesque alojada en el propio servidor.
  - API: `on_sale` en la portada y como filtro del listado; `is_new` y `swatches` en las tarjetas; `announcements` y `social` en `/store`.
  - Panel: campo "Barra de anuncios" en Datos del negocio.
  - Traducciones al español de todos los mensajes de validación (antes se veían claves como `validation.min.string`).
  - Imágenes de demostración dibujadas por código (`infra/demo-art`), incluidas en el repositorio.
- Fase 1 (fundaciones): monorepo con backend Laravel 13 + Filament 5 y storefront Next.js 15.
- Docker Compose para desarrollo y producción, CI en GitHub Actions, scripts de instalación, despliegue, respaldo y restauración.
- Catálogo de las 16 regiones de Chile, roles iniciales y permisos, configuración del negocio, registro de auditoría, tablero de avance de módulos.
- Endpoints de salud `/api/health` y `/api/health/ready` y endpoint público `/api/storefront/v1/store`.
- Sin servicios externos obligatorios: colas, caché, sesiones y búsqueda en PostgreSQL; archivos en el disco del servidor. Redis, Meilisearch y S3 quedan como perfiles opcionales.
- Latido del worker de colas en `/api/health/ready`.
- Guía de instalación en VPS con Webuzo (proxy del dominio y HTTPS desde Webuzo).
- Guía completa de instalación y configuración (`docs/INSTALACION.md`).
