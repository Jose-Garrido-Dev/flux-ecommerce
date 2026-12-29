# Tablero

**Para qué sirve:** ver de un vistazo cómo va el negocio con cifras reales de la tienda. Es la primera página del panel (*Inicio → Tablero*).

## Cómo se calculan las ventas
- **Venta confirmada:** pedido con el pago confirmado (pagado, con reembolso parcial o reembolsado). Los pedidos **pendientes de pago, vencidos o anulados nunca cuentan como ingreso**.
- Las cifras se agrupan por la **fecha en que se confirmó el pago**, en hora de Chile.
- Un reembolso descuenta del período en que se vendió el pedido.
- Pasa el cursor sobre cada tarjeta para ver su definición.

| Indicador | Qué es |
| --- | --- |
| Ingresos confirmados | Total cobrado (con IVA y envío) menos reembolsos. |
| Ventas brutas | Total cobrado antes de reembolsos. |
| Ingresos netos (sin IVA) | Ingresos confirmados menos el IVA que incluyen. |
| Pedidos pagados | Pedidos cuyo pago se confirmó en el período. |
| Ticket promedio | Ventas brutas ÷ pedidos pagados. |
| Reembolsos | Reembolsos completados de los pedidos del período. |
| Margen comercial estimado | Ventas netas − costo de productos − costo de despachos. Solo lo ve quien tiene permiso de Finanzas. |
| Clientes nuevos / recurrentes | Por correo (con o sin cuenta). Nuevo: su primera compra pagada fue en el período. Recurrente: ya había comprado antes. |

## Secciones
- **Alertas:** solo aparecen si hay algo que atender (pedidos pagados hace más de 24 horas sin preparar, transferencias por conciliar, devoluciones por reembolsar, reembolsos fallidos, productos sin stock, correos fallidos, incidencias y errores de courier, problemas de pasarelas, integraciones desactivadas, tareas programadas detenidas). Cada una tiene **Revisar**, que abre el módulo.
- **Alertas del servidor** (solo para usuarios con permiso de sistema): respaldo fallido, atrasado (más de 26 horas) o nunca hecho, poco espacio en disco, cola de tareas atrasada y tareas fallidas. Las mismas llegan por correo; se explican en la guía de instalación, sección 7.5.
- **Ingresos confirmados:** hoy, ayer, esta semana, este mes y este año, cada uno contra el mismo tramo anterior. No depende del período elegido.
- **Indicadores del período:** los indicadores favoritos, comparados con el período anterior de igual duración.
- **Operación:** pedidos creados, pendientes de pago, en preparación, enviados, entregados y cancelados; productos agotados y bajo stock mínimo; carritos abandonados identificables (con correo o cuenta, sin actividad hace más de 1 hora).
- **Gráficos:** ventas (con el período anterior en línea punteada), categorías, medios de pago, métodos de envío, pedidos por estado, regiones y evolución de clientes.
- **Productos más y menos vendidos:** los 10 con más unidades y los 10 publicados con menos (incluye los que no vendieron).
- **Embudo de compra:** carritos creados → con correo o cuenta → pedidos creados → pedidos pagados. Aparece cuando el período tiene al menos 20 carritos. La tienda no mide visitas, por eso parte en el carrito.
- **Actividad reciente:** compras, clientes nuevos, movimientos de inventario, despachos, reembolsos y cambios relevantes en el panel.

## Período
Hoy, Ayer, Últimos 7 días, Últimos 30 días, Mes actual, Mes anterior, Año actual o Rango personalizado (hasta dos años). El período elegido se recuerda mientras dure tu sesión.

## Personalizar
**Personalizar** guarda, solo para tu usuario: el período con que abre el tablero, los indicadores favoritos y qué secciones ver y en qué orden (arrastra para ordenar, apaga las que no uses).

## Exportar
**Exportar resumen** descarga un CSV con los indicadores del período, el período anterior, la variación y la definición de cada uno. Queda registrado en auditoría. Para informes detallados usa **Informes**.

## Ejemplo
Un pedido de $23.800 pagado el 10 de diciembre con un reembolso parcial de $5.950 suma $23.800 a las ventas brutas y $17.850 a los ingresos del 10 de diciembre. Un pedido de $50.000 que sigue pendiente de pago no suma nada.

## Errores frecuentes
- *"Las ventas no coinciden con la cartola del banco":* el tablero agrupa por fecha de confirmación del pago, la cartola por fecha de abono. Usa el informe **Conciliación de pagos**.
- *"El margen parece muy alto":* revisa la tarjeta *Líneas vendidas sin costo*; esas líneas no restan costo.

## Advertencias
- Cada sección solo se muestra a quien tiene permiso sobre ese módulo (por ejemplo, el inventario a quien ve Inventario).
- Las cifras son de gestión. No reemplazan la contabilidad ni las declaraciones al SII.
- Los avisos por correo del servidor los envía el programador de tareas. Para que salgan aunque este se detenga, la guía de instalación (sección 7.5) indica una segunda revisión desde el cron del servidor.

## Relación con otros módulos
Pedidos, Pagos y reembolsos, Inventario, Envíos, Correos, Clientes, Panel financiero e Informes.
