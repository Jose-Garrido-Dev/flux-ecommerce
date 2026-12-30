# Marca de la tienda

**Para qué sirve:** poner el logo, el ícono y el color del panel de esta tienda sin tocar el código. Así la misma base de Flux sirve para cada cliente con su propia identidad.

## Secciones
- **Logo:** se muestra en la cabecera de la tienda, en el panel y en el encabezado de los correos.
- **Ícono:** el símbolo que aparece en la pestaña del navegador y al guardar la tienda en la pantalla del teléfono.
- **Panel de administración:** color de botones y enlaces del panel.

## Campos
| Campo | Explicación |
| --- | --- |
| Logo | PNG o WebP con fondo transparente, horizontal, de al menos 400 px de ancho. Sin logo, la tienda muestra el nombre escrito |
| Logo para fondo oscuro | Opcional. Versión clara del logo, para el modo oscuro de la tienda y del panel |
| Ícono | Cuadrado, de al menos 512 x 512 px. Mejor el símbolo solo, sin texto: en la pestaña se ve muy pequeño |
| Color principal del panel | Código de color, por ejemplo `#4f46e5`. Solo afecta al panel |

## Crear y modificar
Sube las imágenes, elige el color y pulsa **Guardar cambios**. La tienda muestra el logo nuevo en unos segundos. El panel toma el color nuevo al recargar la página.

## Desactivar
Quita la imagen con la **X** y guarda: la tienda vuelve a mostrar el nombre escrito y el ícono por defecto.

## Ejemplos
- Logo horizontal de 800 x 200 px en PNG transparente, logo blanco para fondo oscuro e ícono de 512 x 512 px con la inicial.

## Errores frecuentes
- *El logo se ve borroso:* sube una imagen más grande (al menos el doble del tamaño en que se muestra).
- *El logo tiene un recuadro blanco:* la imagen no tiene fondo transparente. Expórtala en PNG con transparencia.
- *El ícono no cambia en el navegador:* los navegadores guardan el ícono mucho tiempo. Prueba en una ventana privada.

## Recomendaciones
- El nombre de la tienda y la frase breve se cambian en **Configuración → Datos del negocio**; los colores y la tipografía de la tienda, en **Contenido → Temas**.
- Para una tienda nueva, sigue la guía de instalación (sección 12, *Tienda nueva para un cliente*).

## Advertencias
- No se aceptan imágenes SVG: pueden contener código. Usa PNG o WebP.
- Las imágenes quedan en la biblioteca de imágenes. No las borres mientras estén en uso.

## Relaciones con otros módulos
- **Tienda:** cabecera, ícono de la pestaña y del teléfono.
- **Correos:** el logo va en el encabezado de todos los correos.
- **Temas:** los colores de la tienda no dependen de esta pantalla.
- **Auditoría:** cada cambio queda registrado.
