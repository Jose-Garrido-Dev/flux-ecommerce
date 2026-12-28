# Panel financiero

**Para qué sirve:** estimar cuánto gana la tienda en un período, desde las ventas hasta la utilidad comercial. Está en *Inteligencia → Panel financiero*. Requiere permiso de Finanzas.

## Cómo se arma la cifra
| Línea | Cómo se calcula |
| --- | --- |
| Ventas brutas | Total cobrado en pedidos con pago confirmado (con IVA y envío). |
| − Reembolsos | Reembolsos completados de esos pedidos. |
| Ingresos | Lo que quedó cobrado. |
| − IVA | IVA incluido en los ingresos (el de cada pedido, menos la parte reembolsada). |
| Ventas netas | Ingresos sin IVA. |
| − Costo de productos | Costo unitario guardado en cada línea del pedido × cantidad. Los pedidos reembolsados por completo no suman costo. |
| − Costo de despachos | Lo que cobró el courier, registrado en cada despacho. |
| **Margen bruto** | Ventas netas − costo de productos − costo de despachos. |
| − Comisiones de pago | Estimadas con el porcentaje y el monto fijo de *Comisiones y embalaje*. |
| − Embalaje | Costo por pedido × pedidos no reembolsados por completo. |
| − Otros costos operativos | Los de *Costos operativos* con fecha dentro del período. |
| **Utilidad comercial estimada** | Margen bruto − comisiones − embalaje − otros costos. |

Todo va en pesos chilenos. Los costos se ingresan **sin IVA**, porque el IVA de las compras es crédito fiscal.

## De dónde sale el costo de productos
El pedido guarda el costo que tenía la variante al momento de comprar (pestaña *Precios* del producto). Si cambias el costo hoy, los pedidos anteriores no cambian. Una línea sin costo aparece en *Para que la cifra sea más exacta*.

## Período
Igual que el tablero: períodos rápidos o rango personalizado de hasta dos años, agrupado por fecha de pago confirmado, en hora de Chile.

## Ejemplo
Ventas netas $25.000, costo de productos $5.000, despacho $3.000 → margen bruto $17.000. Comisión Webpay 2,95% sobre $47.600 cobrados ($1.404), embalaje $1.000, arriendo $10.000 → utilidad estimada $4.596.

## Errores frecuentes
- *"La comisión sale en cero":* falta configurarla en *Comisiones y embalaje*.
- *"El costo del despacho no aparece":* agrégalo en el despacho del pedido (campo *Costo del courier*).

## Advertencias
- Es una **estimación de gestión**: no es un estado de resultados contable ni reemplaza a tu contador.
- La plataforma no emite boletas ni facturas electrónicas. Queda preparada una interfaz para un emisor certificado ante el SII, que se conecta solo cuando exista uno real y probado.

## Relación con otros módulos
Tablero, Costos operativos, Comisiones y embalaje, Informes, Productos (costo), Pedidos y despachos.
