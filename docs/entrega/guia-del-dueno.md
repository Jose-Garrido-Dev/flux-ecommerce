# Tu tienda Flux: guía para el dueño

Esta guía es para quien administra la tienda día a día. No necesitas saber programar: todo se hace desde el panel. Cada pantalla del panel tiene un botón **Manual de uso** (arriba a la derecha) que explica qué hace y cómo usarla.

## Tus direcciones

Completa esta tabla el día de la entrega:

| | Dirección |
| --- | --- |
| Tu tienda | `https://www.__________.cl` |
| Panel de administración | `https://api.__________.cl/admin` |
| Soporte técnico | nombre, correo y teléfono de quien te instaló la tienda |
| Versión instalada | aparece abajo del menú del panel |

## El primer día

1. Entra al panel con el correo y la contraseña que te entregaron, y **cambia la contraseña** (tu nombre, arriba a la derecha).
2. Configura la **verificación en dos pasos** con una aplicación como Google Authenticator o Microsoft Authenticator. El panel te la pide porque tu cuenta puede ver pagos y finanzas. Guarda los códigos de recuperación en un lugar seguro.
3. Revisa **Configuración → Datos del negocio** y **Configuración → Marca**: tu nombre, RUT, dirección, logo e ícono.
4. Haz una compra de prueba en tu tienda, como si fueras un cliente.

## El día a día

| Qué necesitas | Dónde |
| --- | --- |
| Ver cómo va el negocio | **Tablero** (ventas, pedidos, productos más vendidos) |
| Atender pedidos nuevos | **Ventas → Pedidos**: confirma pagos por transferencia, prepara y despacha |
| Responder una devolución | **Ventas → Devoluciones** |
| Agregar o cambiar productos y precios | **Catálogo → Productos** (o importa una planilla) |
| Ajustar el stock | **Inventario → Existencias** |
| Crear un cupón o una promoción | **Marketing → Cupones / Promociones** |
| Cambiar la portada o una página | **Contenido → Páginas** |
| Ver cuánto ganaste en el mes | **Inteligencia → Panel financiero** e **Informes** |
| Dar acceso a alguien de tu equipo | **Configuración → Usuarios y roles**, con el rol que necesita (Ventas, Inventario, Logística, Marketing, Atención al cliente, Finanzas) |

Los cambios de precios, productos y páginas se ven en la tienda en pocos segundos (como máximo, 5 minutos).

## Lo que no tienes que hacer

- **Respaldos:** se hacen solos todas las noches (base de datos, imágenes y configuración).
- **Actualizaciones:** las hace tu soporte técnico, sin cortar la tienda. Te avisarán qué cambió.
- **Vigilancia del servidor:** si algo deja de funcionar (pagos, correos, espacio en disco, respaldos), el sistema avisa por correo a tu soporte técnico.

## Buenas prácticas

- Crea una cuenta para cada persona. **No compartas tu contraseña**: el panel registra quién hizo cada cambio (Sistema → Auditoría).
- Da a cada persona solo el rol que necesita.
- Si alguien deja tu equipo, desactiva su cuenta ese mismo día.
- No envíes contraseñas ni claves de Webpay por WhatsApp o correo. Si tu soporte necesita una clave, cárgala tú en el panel.

## Cuándo llamar a soporte

- La tienda o el panel no abren.
- Un pago con tarjeta no se confirma en el pedido después de 15 minutos.
- Los clientes dicen que no les llegan los correos de sus pedidos.
- Quieres algo que el panel no permite (un diseño nuevo, una integración con tu sistema contable): tu soporte te dirá si se puede configurar o si hay que desarrollarlo.
