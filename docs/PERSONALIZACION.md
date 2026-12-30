# Guía de personalización por cliente

Cada cliente quiere que su tienda se vea y funcione "a su manera". Esta guía dice dónde va cada cambio para que **las actualizaciones de Flux sigan funcionando** en todas las tiendas. La regla: lo que se puede hacer desde el panel se hace desde el panel; lo que necesita código va en `custom/`; el núcleo no se edita en el servidor de un cliente.

## 1. Desde el panel (sin tocar código)

| Qué quiere el cliente | Dónde | Manual en el panel |
| --- | --- | --- |
| Logo, logo para modo oscuro, ícono de la pestaña, color del panel | Configuración → Marca | `marca` |
| Nombre, razón social, RUT, contacto, redes, frase de la portada, barra de anuncios | Configuración → Datos del negocio | `datos-del-negocio` |
| Estilo de la tienda: tema (7 disponibles, con modo oscuro) y color principal | Contenido → Temas | `temas` |
| Portada y páginas con bloques, menús del encabezado y el pie | Contenido → Páginas / Menús | `paginas`, `menus` |
| Textos de los correos | Correos → Plantillas | `correos` |
| Medios de pago y devoluciones | Configuración → Pagos, Devoluciones | `configuracion-pagos`, `devoluciones` |
| Zonas, tarifas y métodos de despacho | Logística | `zonas-de-envio`, `metodos-de-envio` |
| Cupones, promociones, boletín, blog, SEO | Marketing | cada pantalla |
| Asistente de compra con IA | Inteligencia → Configuración de IA | `configuracion-ia` |
| Quién puede hacer qué | Configuración → Usuarios y roles | `usuarios` |

El logo cargado en **Marca** se usa en la tienda (encabezado y datos para buscadores), en el panel (arriba a la izquierda, con versión para modo oscuro), en los correos y como ícono de la pestaña. Los colores de la tienda los define el tema; el color de **Marca** es solo el del panel.

Todo esto queda en la base de datos y en `storage/` de esa tienda: lo cubre el respaldo diario y ninguna actualización lo pisa.

## 2. Con código, fuera del núcleo: carpeta `custom/`

Para lo que el panel no permite (una integración con el ERP del cliente, una regla de negocio propia, un comando o una tarea programada), el código va en `custom/backend/src/` con el espacio de nombres `Custom\`. Si existe la clase `Custom\CustomServiceProvider`, Laravel la carga sola al arrancar; si no existe, no pasa nada.

```php
<?php
// custom/backend/src/CustomServiceProvider.php
namespace Custom;

use Illuminate\Support\ServiceProvider;

class CustomServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Reaccionar a cambios del núcleo, por ejemplo enviar cada pedido pagado al ERP del cliente
        // (el trabajo pesado va a la cola con un Job propio de Custom\):
        // \App\Domain\Orders\Models\Order::updated(function ($order) {
        //     if ($order->wasChanged('payment_status') && $order->payment_status === 'paid') {
        //         \Custom\Erp\EnviarPedido::dispatch($order->id);
        //     }
        // });
    }
}
```

Reglas:

- **Usa los eventos de los modelos, las Actions y los contratos del núcleo; no copies ni reemplaces sus clases.** Si necesitas un punto de extensión que no existe, agrégalo al núcleo (para todos) y publícalo en una versión.
- **Nunca edites** `backend/app`, `backend/database`, `backend/config` ni `storefront/src` en el servidor de un cliente. `deploy.sh` avisa si encuentra cambios ahí, porque chocarán con la próxima actualización.
- Una tabla propia del cliente va en una migración dentro de `custom/backend/database/migrations/` y se registra desde el proveedor con `$this->loadMigrationsFrom(__DIR__.'/../database/migrations')`.
- Todo lo visible va en español, igual que el núcleo.
- La carpeta `custom/` entra en la imagen de Docker en cada despliegue (`/var/www/custom`).

### Cómo guardar `custom/` de cada cliente

El código del cliente vive en una rama propia del repositorio, `cliente/<nombre>`, que parte de una versión publicada y **solo** agrega archivos dentro de `custom/`:

```bash
git checkout -b cliente/casa-nordica v1.0.0
# ... archivos en custom/ ...
git commit -m "Casa Nórdica: envío de pedidos al ERP"
```

Para actualizar esa tienda a una versión nueva: `git fetch --tags && git rebase v1.1.0` en esa rama y luego `./infra/scripts/deploy.sh` en el servidor. Como la rama solo toca `custom/`, el rebase no tiene conflictos.

## 3. Cambios en la tienda (Next.js)

La tienda se adapta con temas, bloques de página y menús desde el panel. Si un cliente pide un diseño o un bloque que no existe, **se agrega al núcleo como opción configurable** (un tema nuevo, un bloque nuevo, una opción más en un tema) y queda disponible para todas las tiendas en la siguiente versión. No se mantienen copias de la tienda por cliente: serían imposibles de actualizar.

## 4. Antes de aceptar un pedido de personalización

1. ¿Se puede con el panel? Muéstraselo al cliente.
2. ¿Le sirve a más de un cliente? Va al núcleo, configurable y apagado por defecto.
3. ¿Es solo de este cliente? Va en `custom/`, en su rama, con sus pruebas.
4. Anótalo en la planilla de clientes (VERSIONES.md, sección 6) para revisarlo en cada actualización.
