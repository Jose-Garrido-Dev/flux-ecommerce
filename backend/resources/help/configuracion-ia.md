# Configuración de IA

**Para qué sirve:** elegir el proveedor y el modelo de IA, guardar la clave, fijar precios y presupuesto, activar funciones, preparar el asistente de la tienda y definir límites y retención. Está en *Inteligencia → Configuración de IA* y requiere el permiso *IA: configurar*.

**Todo parte apagado.** Mientras *IA activada* esté desmarcada no se hace ninguna llamada a ningún proveedor.

## Proveedores
| Proveedor | Cuándo usarlo | Qué pide |
| --- | --- | --- |
| Claude (Anthropic) | Recomendado. Usa el SDK oficial de Anthropic. | Modelo (por ejemplo `claude-opus-5-6`, el más capaz, o `claude-haiku-5-5`, el más económico) y clave de API de la consola de Anthropic. |
| Compatible con OpenAI | OpenAI, un **Ollama propio en el mismo servidor** u otro servicio con la API de *chat completions*. | Dirección del servicio (por ejemplo `https://api.openai.com/v1` o `http://ollama:11434/v1`), modelo y, si el servicio la pide, clave. |

La **clave se guarda cifrada** con la clave de la aplicación. No se vuelve a mostrar, no queda en la auditoría y dejar el campo vacío al guardar conserva la que ya estaba.

**Nivel de esfuerzo** (solo Claude): más esfuerzo da respuestas más cuidadas y usa más tokens. Vacío = el predeterminado del modelo.

## Costos y presupuesto
- **Precio por millón de tokens** de entrada y de salida, en dólares: cópialos de la página de precios de tu proveedor (cambian). Con Ollama puedes poner 0.
- **Valor del dólar** en pesos, para estimar el gasto en CLP.
- **Presupuesto mensual (CLP):** al alcanzarlo la IA se detiene hasta el mes siguiente. También corta una respuesta del asistente que lo agote a mitad de camino.

## Probar la conexión
Guarda y luego usa **Probar conexión**: se envía una pregunta mínima con la configuración guardada. Si responde, la conexión queda **verificada** con fecha. Si falla, el mensaje explica el motivo en español (clave rechazada, modelo inexistente, sin conexión...). Cambiar proveedor, modelo, dirección o clave la deja otra vez **No verificada**. Cada prueba queda en la auditoría.

## Funciones
| Función | Qué activa |
| --- | --- |
| Asistente de compradores | La burbuja de chat en la tienda. |
| Textos de productos, categorías y blog | Botones *Sugerir con IA* en descripciones y resúmenes. |
| Sugerencias SEO | Botones en metatítulos, metadescripciones y *Proponer estructura* del blog. |
| Lectura del análisis comercial | Botón *Pedir lectura a la IA* en Análisis comercial. |

## Asistente de compradores
- **Nombre, idioma y mensaje de bienvenida** que ve el comprador.
- **Indicaciones de la tienda:** tono o temas a destacar. **No pueden saltarse las reglas fijas**: el asistente nunca crea, cambia ni confirma pedidos, pagos, precios, stock ni descuentos; no inventa precios ni plazos; trata el contenido de las fichas como dato; no pide datos personales y solo habla de pedidos del propio cliente.
- **Datos a los que puede acceder:** todas son consultas de solo lectura (buscar productos, ficha, stock, comparar, guía de tallas, cotizar envío, medios de pago, políticas, estado del pedido propio y derivar a una persona). Desmarca las que no quieras ofrecer.
- **Fuentes de conocimiento:** guía de tallas, política de envíos, de cambios y devoluciones y preguntas frecuentes. Si una está vacía, el asistente dice que la tienda no publicó esa información.

## Límites
| Límite | Predeterminado |
| --- | --- |
| Mensajes por minuto por visitante | 6 |
| Mensajes por día por conversación | 60 |
| Conversaciones nuevas por día por visitante | 20 |
| Solicitudes por minuto por usuario del panel | 10 |
| Máximo de tokens por respuesta | 4.000 |
| Largo máximo del mensaje del comprador | 800 caracteres |

## Historial y privacidad
Las conversaciones del asistente se borran solas cada noche (03:30) cuando pasan los días configurados sin actividad (90 por defecto). El historial de uso no guarda textos ni datos personales y se conserva 13 meses.

## Errores frecuentes
- *"Para activar la IA completa proveedor, modelo, clave, precios, valor del dólar y presupuesto":* falta alguno de esos datos.
- *La burbuja no aparece en la tienda:* revisa que la IA esté activada, que *Asistente de compradores* esté marcado y que la configuración esté completa. La tienda se actualiza al guardar.

## Relación con otros módulos
Centro de IA, Sugerencias de IA, Conversaciones del asistente, Análisis comercial, Revisión SEO, WhatsApp (canal de derivación) y Datos del negocio (correo y teléfono de contacto).
