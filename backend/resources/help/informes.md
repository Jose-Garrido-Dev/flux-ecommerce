# Informes

**Para qué sirve:** revisar y exportar a Excel, CSV o PDF las ventas, costos, márgenes, IVA, reembolsos, pagos e inventario. Está en *Inteligencia → Informes*. Ver informes requiere el permiso *Informes: ver*; exportar, *Informes: exportar*.

## Informes disponibles
| Informe | Qué muestra |
| --- | --- |
| Ventas por período | Por día (rangos de hasta 62 días) o por mes: pedidos, ventas brutas, descuentos, reembolsos, ingresos, IVA y ventas netas. |
| Ventas por categoría | Según la categoría principal del producto. Con IVA, después de descuentos, antes de reembolsos. |
| Ventas por producto | Unidades y montos por SKU. |
| Ventas por marca | Según la marca del producto. |
| Márgenes por producto | Venta neta − costo de cada línea; marca las líneas sin costo. |
| Costos | Costo de productos, despachos, comisiones estimadas, embalaje y costos operativos. Sin IVA. |
| IVA | Por mes: IVA de ventas, IVA de reembolsos, IVA neto y base neta. |
| Reembolsos | Reembolsos registrados en el período (por fecha del reembolso), con su resultado. |
| Conciliación de pagos | Pagos confirmados con orden en la pasarela, código de autorización y referencia, para comparar con la cartola o el informe de Transbank. |
| Inventario valorizado | Stock físico de hoy por bodega × costo actual. No usa período. |

## Cómo usarlo
1. Elige el **informe**, el **período** y el **formato**.
2. **Vista previa** muestra las primeras 50 filas en pantalla (con totales si caben).
3. **Exportar** prepara el archivo en segundo plano. Aparece en *Mis informes exportados*; la tabla se actualiza sola hasta que esté **Listo**. Luego **Descargar**.

## Formatos
- **Excel (.xlsx):** con formato de pesos y una fila de totales.
- **CSV:** separado por punto y coma, con acentos correctos al abrirlo en Excel en español.
- **PDF:** para imprimir o enviar. Muestra hasta 2.000 filas; para más, usa Excel o CSV.

Los archivos se generan en el servidor de la tienda, sin servicios externos, y quedan en su disco. Solo quien pidió el informe puede descargarlo. Cada exportación y descarga queda en auditoría.

## Errores frecuentes
- *"El informe quedó en cola":* el procesador de colas no está corriendo (ver guía de instalación). El tablero muestra la alerta *Tareas programadas detenidas*.
- *"Falló":* revisa el registro del servidor (`storage/logs`).

## Advertencias
- El informe **IVA** es una estimación de gestión: no reemplaza el registro de ventas ni la declaración en el SII.
- Los informes contienen datos de clientes y costos: compártelos solo con quien corresponda.

## Relación con otros módulos
Tablero, Panel financiero, Costos operativos, Comisiones y embalaje, Pedidos, Pagos e Inventario.
