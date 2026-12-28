# Análisis comercial

**Para qué sirve:** detectar qué productos no rotan, cuáles suben o bajan, qué se está por agotar, qué se compra junto y qué podría promocionarse. Está en *Inteligencia → Análisis comercial* y requiere *Informes: ver* o *IA: ver*.

**Las cifras se calculan con los datos reales de la tienda, sin IA.** Solo cuentan pedidos con pago confirmado. Elige el período (30, 60 o 90 días); se compara con el mismo número de días anterior.

## Secciones
| Sección | Regla |
| --- | --- |
| Baja rotación | Productos activos con stock y sin ventas en el período, ordenados por el valor del stock a costo. |
| Problemas de inventario | Agotados con ventas recientes; stock que alcanza para menos de 14 días al ritmo actual; variantes con stock sin costo registrado. |
| Demanda al alza / a la baja | Cambio de unidades frente al período anterior (mínimo 3 unidades entre ambos). |
| Se compran juntos | Pares de productos en un mismo pedido en los últimos 180 días, 2 veces o más. |
| Candidatos a promoción | Sin ventas en el período, al menos 3 unidades y margen del último año de 30 % o más. |
| Tendencia por categoría | Unidades por categoría principal. |

## Lectura de la IA
Con la función *Lectura del análisis comercial* activa, **Pedir lectura a la IA** envía solo las cifras agregadas de la página (nombres de productos y categorías, unidades y montos; ningún dato de clientes) y muestra de 4 a 8 acciones priorizadas. Queda guardada con la fecha, quién la pidió y las cifras usadas.

**Las recomendaciones no equivalen a pronósticos garantizados.** La IA no cambia precios, stock ni promociones: eso lo decides tú en los módulos correspondientes.

## Advertencias
- Sin costos registrados no se puede calcular el margen ni valorizar el stock (ver *Productos → Precios*).
- Los productos sin control de stock no aparecen en baja rotación ni en inventario.

## Relación con otros módulos
Informes, Panel financiero, Existencias, Promociones, Cupones y Configuración de IA.
