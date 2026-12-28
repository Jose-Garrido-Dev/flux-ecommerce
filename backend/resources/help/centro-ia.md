# Centro de IA

**Para qué sirve:** ver de un vistazo si la IA está activa y verificada, cuánto se gastó este mes contra el presupuesto, cómo se usa cada función y qué quedó pendiente. Está en *Inteligencia → Centro de IA* y requiere el permiso *IA: ver*.

## Qué muestra
- **Conexión:** apagada, activa y verificada, o activa pero **No verificada** (nunca se probó, o cambió el proveedor, el modelo, la dirección o la clave desde la última prueba).
- **Gasto del mes:** costo estimado en pesos con los precios por millón de tokens y el valor del dólar que configuraste. Es el mes calendario de Chile. Al llegar al presupuesto, toda la IA se detiene hasta el mes siguiente o hasta que lo aumentes.
- **Uso por función:** solicitudes, tokens y costo del asistente, los textos de catálogo y blog, SEO, el análisis comercial y las pruebas de conexión.
- **Pendientes:** sugerencias por revisar, conversaciones del mes y cuántas pidieron hablar con una persona.

## Historial de IA
*Inteligencia → Historial de IA* lista cada solicitud con fecha, función, quién la pidió (usuario del panel, cliente o visitante), modelo, tokens, costo estimado, duración y resultado. **No guarda el texto enviado ni datos personales.** Se conserva 13 meses para el control de gasto.

Estados:
| Estado | Significado |
| --- | --- |
| Correcta | El proveedor respondió. |
| Error del proveedor | Clave inválida, modelo inexistente, límite del proveedor o sin conexión. El detalle aparece bajo el estado. |
| Bloqueada | No se llamó (o se cortó) por presupuesto. |
| Respuesta con formato inválido | La IA no devolvió lo pedido (por ejemplo, un texto más largo que el permitido); no se guardó nada. |

## Advertencias
- El costo es una **estimación**: la factura real la emite tu proveedor. Revisa allá el consumo exacto.
- Con un modelo propio (Ollama en tu servidor) el costo puede ser 0; igual conviene un presupuesto para que la configuración quede completa.

## Relación con otros módulos
Configuración de IA, Sugerencias de IA, Conversaciones del asistente, Análisis comercial y Auditoría.
