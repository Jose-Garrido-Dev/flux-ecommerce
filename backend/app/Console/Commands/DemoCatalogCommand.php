<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Media;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Jobs\RevalidateStorefront;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\PageService;
use App\Domain\Inventory\Models\InventoryLevel;
use App\Domain\Pricing\Models\TaxClass;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Catálogo de DEMOSTRACIÓN para desarrollo y pruebas visuales.
 *
 * Se niega a correr en producción (regla: nada de datos ficticios en producción).
 * Todo lo que crea queda marcado: SKU con prefijo DEMO-, slugs con prefijo demo-
 * e imágenes en la carpeta demo/. `--remove` lo borra sin tocar datos reales.
 */
class DemoCatalogCommand extends Command
{
    protected $signature = 'flux:demo {--remove : Elimina el catálogo de demostración}';

    protected $description = 'Crea (o elimina) un catálogo de demostración. Solo desarrollo.';

    private const HOME_TITLE = 'Portada de demostración';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('flux:demo no se puede usar en producción: la tienda solo debe mostrar datos reales.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            $this->remove();
            RevalidateStorefront::dispatch(['catalog', 'home', 'pages']);
            $this->info('Catálogo de demostración eliminado.');

            return self::SUCCESS;
        }

        if (Product::query()->where('slug', 'like', 'demo-%')->exists()) {
            $this->warn('El catálogo de demostración ya existe. Usa --remove para borrarlo primero.');

            return self::SUCCESS;
        }

        mt_srand(2026);
        DB::transaction(fn () => $this->create());
        RevalidateStorefront::dispatch(['catalog', 'home', 'pages']);
        $this->info('Catálogo de demostración creado: '.Product::query()->where('slug', 'like', 'demo-%')->count().' productos.');
        $this->line('Para quitarlo: php artisan flux:demo --remove');

        return self::SUCCESS;
    }

    /** Datos en database/demo/catalogo.json; las fotos ya preparadas, en database/demo/images. */
    private function create(): void
    {
        $data = json_decode((string) file_get_contents(database_path('demo/catalogo.json')), true, flags: JSON_THROW_ON_ERROR);
        $tax = TaxClass::query()->where('is_default', true)->first();

        $color = Attribute::query()->firstOrCreate(['code' => 'color'], [
            'name' => 'Color', 'type' => 'color', 'display' => 'swatch',
            'is_filterable' => true, 'is_variant_axis' => true, 'position' => 1,
        ]);
        $size = Attribute::query()->firstOrCreate(['code' => 'talla'], [
            'name' => 'Talla', 'type' => 'select', 'display' => 'pill',
            'is_filterable' => true, 'is_variant_axis' => true, 'position' => 2,
        ]);
        $material = Attribute::query()->firstOrCreate(['code' => 'material'], [
            'name' => 'Material', 'type' => 'select', 'display' => 'select',
            'is_filterable' => true, 'position' => 3,
        ]);

        $colors = [];
        foreach ($data['colores'] as $value => [$label, $hex]) {
            $colors[$value] = AttributeValue::query()->firstOrCreate(
                ['attribute_id' => $color->id, 'value' => $value],
                ['label' => $label, 'color_hex' => $hex, 'position' => count($colors)],
            );
        }
        $sizes = [];
        foreach (collect($data['productos'])->pluck('tallas')->flatten()->filter()->unique()->sort() as $value) {
            $sizes[$value] = AttributeValue::query()->firstOrCreate(
                ['attribute_id' => $size->id, 'value' => (string) $value],
                ['label' => (string) $value, 'position' => $value],
            );
        }
        $materials = [];
        foreach ($data['materiales'] as $value => $label) {
            $materials[$value] = AttributeValue::query()->firstOrCreate(
                ['attribute_id' => $material->id, 'value' => $value],
                ['label' => $label],
            );
        }

        $brands = collect($data['marcas'])->map(fn ($home, $name) => Brand::query()->create([
            'name' => $name, 'slug' => 'demo-'.Str::slug($name), 'show_on_home' => $home,
            'description' => 'Marca de demostración.',
        ]))->values();

        $categories = [];
        foreach ($data['categorias'] as $p => $c) {
            $parent = $categories[$c['nombre']] = Category::query()->create([
                'name' => $c['nombre'], 'slug' => 'demo-'.Str::slug($c['nombre']),
                'position' => $p, 'on_home' => true, 'description' => $c['texto'],
                'image_media_id' => $this->image('rubro-'.Str::slug($c['nombre']), $c['nombre'])->id,
            ]);
            foreach ($c['hijas'] ?? [] as $i => $child) {
                $categories[$child] = Category::query()->create([
                    'name' => $child, 'slug' => 'demo-'.Str::slug($child), 'parent_id' => $parent->id, 'position' => $i,
                ]);
            }
        }

        $products = [];
        foreach ($data['productos'] as $i => $p) {
            $products[$p['nombre']] = $this->createProduct($i, $p, [
                'brand' => $brands[$i % $brands->count()], 'category' => $categories[$p['categoria']], 'tax' => $tax,
                'color' => $color, 'colors' => $colors, 'size' => $size, 'sizes' => $sizes,
                'material' => $material, 'materials' => $materials,
            ]);
        }

        $this->createHome($products);
    }

    private function createProduct(int $i, array $p, array $ctx): Product
    {
        $name = $p['nombre'];
        $slug = 'demo-'.Str::slug($name);
        $materialValue = $ctx['materials'][$p['material']];
        $sizes = $p['tallas'] ?? [null];

        $product = Product::query()->create([
            'name' => $name,
            'slug' => $slug,
            'short_description' => $p['texto'],
            'description' => "<p>{$p['texto']}</p><ul><li>Material: {$materialValue->label}</li><li>Producto de demostración</li></ul>",
            'brand_id' => $ctx['brand']->id,
            'primary_category_id' => $ctx['category']->id,
            'tax_class_id' => $ctx['tax']?->id,
            'status' => ProductStatus::Active,
            'featured' => $p['destacado'] ?? false,
            'has_variants' => count($p['colores']) * count($sizes) > 1,
            'published_at' => now()->subDays(crc32($slug) % 60)->subMinutes($i),
        ]);
        $product->categories()->attach($ctx['category']->id);
        $product->attributeValues()->create(['attribute_id' => $ctx['material']->id, 'attribute_value_id' => $materialValue->id]);

        $position = 0;
        $variantPosition = 0;
        foreach ($p['colores'] as $colorKey => $photos) {
            $label = $colorKey === '' ? '' : ', '.Str::lower($ctx['colors'][$colorKey]->label);
            $front = null;
            $mediaIds = [];
            foreach (array_keys($photos) as $n) {
                $media = $this->image(implode('-', array_filter([$slug, $colorKey, $n + 1])), $name.$label);
                $product->media()->attach($media->id, ['position' => $position, 'is_primary' => $position === 0]);
                $position++;
                $front ??= $media;
                $mediaIds[] = $media->id;
            }

            foreach ($sizes as $sizeKey) {
                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    'sku' => Str::upper(implode('-', array_filter(['DEMO', sprintf('%02d', $i + 1), $colorKey, $sizeKey]))),
                    'is_default' => $variantPosition === 0,
                    'position' => $variantPosition++,
                    'weight_g' => $sizeKey ? 900 : 5000 + mt_rand(0, 20) * 500,
                    'image_media_id' => $front->id,
                ]);
                if ($colorKey !== '' && $sizeKey === $sizes[0]) {
                    // Cada foto queda asociada a su color: la ficha muestra solo las del color elegido
                    $product->media()->updateExistingPivot($mediaIds, ['variant_id' => $variant->id]);
                }
                if ($colorKey !== '') {
                    $variant->attributeValues()->attach($ctx['colors'][$colorKey]->id, ['attribute_id' => $ctx['color']->id]);
                }
                if ($sizeKey) {
                    $variant->attributeValues()->attach($ctx['sizes'][$sizeKey]->id, ['attribute_id' => $ctx['size']->id]);
                }

                $sale = isset($p['oferta']) ? (int) (floor($p['precio'] * (100 - $p['oferta']) / 100000) * 1000 + 990) : null;
                $variant->prices()->create([
                    'currency' => 'CLP',
                    'price_amount' => $p['precio'],
                    'sale_amount' => $sale,
                    'sale_ends_at' => $sale ? now()->addDays(10) : null,
                ]);

                // Stock de demostración directo en la bodega principal (sin movimientos, para poder borrarlo):
                // algunas variantes agotadas y otras con pocas unidades, para ver cada estado en la tienda
                $stock = ($variantPosition * 7 + $i * 3) % 13;
                InventoryLevel::query()->where('variant_id', $variant->id)->update(['on_hand' => $stock < 2 && $variantPosition > 1 ? 0 : $stock + 2]);
            }
        }

        return $product;
    }

    /**
     * Portada de ejemplo hecha con el constructor de páginas: se puede editar en Contenido → Páginas.
     * Si la tienda ya tiene una portada propia, no se toca.
     *
     * @param  array<string, Product>  $products
     */
    private function createHome(array $products): void
    {
        if (Page::query()->where('type', 'home')->exists()) {
            return;
        }
        $ids = fn (string ...$names) => array_map(fn ($n) => $products[$n]->id, $names);
        $link = fn (string $name) => '/producto/'.$products[$name]->slug;
        $slide = fn (string $cutout, string $title, string $text, string $button, string $url, string $color) => [
            'title' => $title, 'subtitle' => $text, 'image' => $this->image("recorte-$cutout", $title)->id, 'image_style' => 'cutout',
            'color' => $color, 'button_label' => $button, 'button_link' => $url,
        ];
        $pages = app(PageService::class);
        $page = $pages->create(['title' => self::HOME_TITLE, 'type' => 'home'], [
            ['type' => 'slides', 'data' => ['items' => [
                $slide('zapatilla', 'Encuentra algo que te encante', 'Calzado, tecnología, hogar, deporte y más en un solo lugar.', 'Ver catálogo', '/catalogo', '1'),
                $slide('maleta', 'Lista para salir', 'La Maleta de Cabina viene en cuatro colores.', 'Conocer la maleta', $link('Maleta de Cabina'), '2'),
                $slide('parlante', 'Sube el volumen', 'Sonido grande en un parlante que cabe en la mano.', 'Escuchar más', $link('Parlante Compacto'), '3'),
                $slide('vajilla', 'La mesa, a todo color', 'Doce piezas para servir como te gusta.', 'Ver la vajilla', $link('Vajilla Caleta'), '4'),
            ]]],
            ['type' => 'categories', 'data' => ['title' => 'Compra por categoría']],
            ['type' => 'products', 'data' => ['title' => 'Los más elegidos', 'source' => 'featured', 'limit' => 10, 'layout' => 'carousel', 'link' => '/catalogo']],
            ['type' => 'marquee', 'data' => ['items' => array_map(
                fn ($c) => ['text' => $c, 'link' => '/categoria/demo-'.Str::slug($c)],
                ['Tecnología', 'Bolsos', 'Calzado', 'Hogar', 'Cocina', 'Deporte', 'Viaje', 'Mascotas'],
            )]],
            ['type' => 'look', 'data' => [
                'title' => 'Escapada de fin de semana', 'image' => $this->image('escena-viaje', 'Maleta naranja abierta sobre una banca de madera')->id,
                'text' => 'Todo lo que necesitas para salir el viernes y volver el domingo.',
                'product_ids' => $ids('Maleta de Cabina', 'Mochila de Montaña', 'Paraguas Compacto'),
            ]],
            ['type' => 'products', 'data' => ['title' => 'En oferta por pocos días', 'source' => 'on_sale', 'limit' => 4, 'layout' => 'grid', 'link' => '/catalogo?on_sale=1', 'link_label' => 'Ver ofertas']],
            ['type' => 'banner', 'data' => [
                'title' => 'Aquí manda el gato', 'text' => 'Refugio por dentro, asiento por fuera. La Casa para Gatos se lleva bien con toda la casa.',
                'image' => $this->image('escena-gato', 'Gato dentro de una casa de felpa gris con patas de madera')->id,
                'button_label' => 'Ver la casa', 'link' => $link('Casa para Gatos'),
            ]],
            ['type' => 'products', 'data' => ['title' => 'Recién llegados', 'source' => 'newest', 'limit' => 8, 'layout' => 'grid', 'link' => '/catalogo?sort=newest']],
            ['type' => 'look', 'data' => [
                'title' => 'Hoy se come rico', 'image' => $this->image('escena-mesa', 'Platos calipso sobre una mesa de madera')->id,
                'text' => 'Una sartén que dura para siempre y una mesa que da gusto mirar.', 'image_side' => 'right',
                'product_ids' => $ids('Vajilla Caleta', 'Sartén de Hierro', 'Lámpara Domo'),
            ]],
            ['type' => 'brands', 'data' => ['title' => 'Nuestras marcas']],
        ]);
        $pages->publish($page);
    }

    private function removeHome(): void
    {
        $page = Page::query()->where('type', 'home')->where('title', self::HOME_TITLE)->first();
        if (! $page) {
            return;
        }
        if ($page->versions()->count() > 1) {
            // La editaron: se conserva el trabajo como borrador, sin mostrarla en la tienda
            app(PageService::class)->unpublish($page);
            $this->warn('La portada de demostración fue editada: quedó como borrador en Contenido → Páginas.');

            return;
        }
        $page->update(['published_version_id' => null]);
        $page->versions()->delete();
        $page->delete();
    }

    private function remove(): void
    {
        DB::transaction(function () {
            $this->removeHome();
            $products = Product::query()->where('slug', 'like', 'demo-%')->get();
            $products->each->delete();

            Category::query()->where('slug', 'like', 'demo-%')->orderByDesc('depth')->get()->each->delete();
            Brand::query()->where('slug', 'like', 'demo-%')->delete();

            Media::query()->where('path', 'like', 'demo/%')->get()->each(function (Media $m) {
                Storage::disk($m->disk)->delete($m->path);
                $m->delete();
            });
        });
    }

    /**
     * Copia una imagen de demostración ya generada (database/demo/images, ver
     * infra/demo-fotos/construir.py) al disco público. No descarga nada de internet.
     */
    private function image(string $name, ?string $alt = null): Media
    {
        $source = database_path("demo/images/$name.webp");
        $bytes = file_get_contents($source);
        [$width, $height] = getimagesizefromstring($bytes);

        $path = "demo/$name.webp";
        Storage::disk('public')->put($path, $bytes);

        return Media::query()->create([
            'disk' => 'public', 'path' => $path, 'mime' => 'image/webp', 'size' => strlen($bytes),
            'width' => $width, 'height' => $height, 'checksum' => hash('sha256', $bytes), 'alt' => $alt,
        ]);
    }
}
