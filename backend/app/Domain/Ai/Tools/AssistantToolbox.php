<?php

namespace App\Domain\Ai\Tools;

use App\Domain\Ai\Data\ToolDefinition;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Support\Untrusted;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ProductPresenter;
use App\Domain\Catalog\Services\ProductSearch;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Marketing\Services\WhatsAppSettings;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderTokens;
use App\Domain\Orders\Services\PaymentSettings;
use App\Domain\Shipping\Models\Region;
use App\Domain\Shipping\Services\RateEngine;
use App\Domain\Shipping\Services\ShippingPackage;
use App\Domain\System\Services\SettingsRepository;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Herramientas del asistente de compradores. Todas son de SOLO LECTURA: ninguna crea, cambia ni confirma
 * pedidos, pagos, precios ni stock. Un nombre que no esté aquí se rechaza, aunque el modelo lo pida.
 */
class AssistantToolbox
{
    public const MAX_RESULTS = 5;

    public function __construct(
        private readonly ProductSearch $search,
        private readonly ProductPresenter $presenter,
        private readonly InventoryService $inventory,
        private readonly RateEngine $rates,
        private readonly PaymentSettings $payments,
        private readonly SettingsRepository $settings,
        private readonly WhatsAppSettings $whatsapp,
    ) {}

    /** @return array<int, ToolDefinition> solo las habilitadas en la configuración */
    public function definitions(AiSetting $settings): array
    {
        return array_values(array_filter(
            $this->all(),
            fn (ToolDefinition $t) => $settings->toolEnabled($t->name),
        ));
    }

    /** @return array<int, ToolDefinition> */
    public function all(): array
    {
        $slug = ['type' => 'string', 'description' => 'Identificador del producto (slug) obtenido de search_products.'];

        return [
            new ToolDefinition('search_products', 'Busca productos publicados del catálogo por texto, categoría o precio máximo. Devuelve hasta 5.', [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Qué busca el cliente, en pocas palabras.'],
                    'max_price' => ['type' => 'integer', 'description' => 'Precio máximo en pesos chilenos, IVA incluido.'],
                    'in_stock' => ['type' => 'boolean', 'description' => 'Solo productos con stock.'],
                ],
                'required' => ['query'],
            ]),
            new ToolDefinition('get_product', 'Ficha de un producto: descripción, precio, variantes, especificaciones y disponibilidad.', [
                'type' => 'object', 'properties' => ['slug' => $slug], 'required' => ['slug'],
            ]),
            new ToolDefinition('get_availability', 'Disponibilidad de cada variante de un producto (con stock, pocas unidades, agotado).', [
                'type' => 'object', 'properties' => ['slug' => $slug], 'required' => ['slug'],
            ]),
            new ToolDefinition('compare_products', 'Compara de 2 a 4 productos: precio, marca, especificaciones y disponibilidad.', [
                'type' => 'object',
                'properties' => ['slugs' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 2, 'maxItems' => 4]],
                'required' => ['slugs'],
            ]),
            new ToolDefinition('size_guide', 'Guía de tallas y medidas de la tienda y, si se indica, las medidas de un producto.', [
                'type' => 'object', 'properties' => ['slug' => $slug],
            ]),
            new ToolDefinition('shipping_quote', 'Cotiza el envío a una región y comuna de Chile. Con un producto usa su peso; si no, un paquete de 1 kg.', [
                'type' => 'object',
                'properties' => [
                    'region' => ['type' => 'string', 'description' => 'Nombre o número romano de la región, por ejemplo "Metropolitana" o "V".'],
                    'commune' => ['type' => 'string', 'description' => 'Comuna, por ejemplo "Providencia".'],
                    'slug' => $slug,
                    'quantity' => ['type' => 'integer', 'description' => 'Unidades, por defecto 1.'],
                ],
                'required' => ['region'],
            ]),
            new ToolDefinition('payment_methods', 'Medios de pago disponibles en la tienda.', ['type' => 'object', 'properties' => new \stdClass]),
            new ToolDefinition('store_policies', 'Políticas de la tienda: envíos, cambios y devoluciones, y preguntas frecuentes.', ['type' => 'object', 'properties' => new \stdClass]),
            new ToolDefinition('my_order_status', 'Estado de un pedido del cliente que conversa. Solo funciona si inició sesión o abrió el chat desde el enlace de su pedido.', [
                'type' => 'object',
                'properties' => ['order_number' => ['type' => 'string', 'description' => 'Número del pedido, si el cliente lo indicó.']],
            ]),
            new ToolDefinition('handoff_to_human', 'Deriva la conversación a una persona del equipo cuando el cliente lo pide o el asistente no puede resolver.', [
                'type' => 'object',
                'properties' => ['reason' => ['type' => 'string', 'description' => 'Motivo breve.']],
                'required' => ['reason'],
            ]),
        ];
    }

    /** Reglas de validación de cada herramienta (además del esquema que ve el modelo). */
    private function rules(string $name): ?array
    {
        $slug = ['required', 'string', 'max:180', 'regex:/^[a-z0-9-]+$/'];

        return match ($name) {
            'search_products' => ['query' => ['required', 'string', 'max:100'], 'max_price' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'in_stock' => ['nullable', 'boolean']],
            'get_product', 'get_availability' => ['slug' => $slug],
            'compare_products' => ['slugs' => ['required', 'array', 'min:2', 'max:4'], 'slugs.*' => $slug],
            'size_guide' => ['slug' => ['nullable', 'string', 'max:180', 'regex:/^[a-z0-9-]+$/']],
            'shipping_quote' => ['region' => ['required', 'string', 'max:60'], 'commune' => ['nullable', 'string', 'max:80'], 'slug' => ['nullable', 'string', 'max:180', 'regex:/^[a-z0-9-]+$/'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:50']],
            'payment_methods', 'store_policies' => [],
            'my_order_status' => ['order_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/']],
            'handoff_to_human' => ['reason' => ['required', 'string', 'max:300']],
            default => null,
        };
    }

    /**
     * Ejecuta una llamada del modelo. Devuelve [contenido JSON, es_error].
     *
     * @return array{0: string, 1: bool}
     */
    public function run(string $name, ?array $args, AssistantContext $ctx, AiSetting $settings): array
    {
        $rules = $this->rules($name);
        if ($rules === null || ! $settings->toolEnabled($name)) {
            return [Untrusted::json(['error' => 'Herramienta no disponible. Solo puedes usar las herramientas de consulta listadas.']), true];
        }
        if ($args === null) {
            return [Untrusted::json(['error' => 'Los argumentos no son JSON válido.']), true];
        }
        $known = array_keys($rules);
        $extra = array_diff(array_keys($args), $known, array_map(fn ($k) => explode('.', $k)[0], $known));
        $validator = Validator::make($args, $rules);
        if ($extra !== [] || $validator->fails()) {
            return [Untrusted::json(['error' => 'Argumentos no válidos para '.$name.'.']), true];
        }
        $args = $validator->validated();

        return [Untrusted::json(['datos' => match ($name) {
            'search_products' => $this->searchProducts($args, $ctx),
            'get_product' => $this->getProduct($args['slug'], $ctx),
            'get_availability' => $this->availability($args['slug']),
            'compare_products' => $this->compare($args['slugs'], $ctx),
            'size_guide' => $this->sizeGuide($args['slug'] ?? null, $settings),
            'shipping_quote' => $this->shippingQuote($args),
            'payment_methods' => $this->paymentMethods(),
            'store_policies' => $this->policies($settings),
            'my_order_status' => $this->orderStatus($args['order_number'] ?? null, $ctx),
            'handoff_to_human' => $this->handoff($ctx),
        }]), false];
    }

    private function find(string $slug): ?Product
    {
        return Product::query()->visible()->where('slug', $slug)->with(ProductPresenter::DETAIL_RELATIONS)->first();
    }

    private function remember(Product $product, AssistantContext $ctx): void
    {
        if (count($ctx->products) < 4 || isset($ctx->products[$product->slug])) {
            $ctx->products[$product->slug] = $this->presenter->card($product);
        }
    }

    private function brief(Product $product, array $card): array
    {
        return [
            'slug' => $product->slug,
            'nombre' => Untrusted::text($product->name, 160),
            'marca' => $product->brand ? Untrusted::text($product->brand->name, 80) : null,
            'precio_clp' => $card['price']['amount'] ?? null,
            'precio_antes_clp' => $card['price']['compare_at'] ?? null,
            'precio_varia_por_variante' => (bool) ($card['price']['varies'] ?? false),
            'con_stock' => $card['in_stock'],
            'url' => '/producto/'.$product->slug,
        ];
    }

    private function searchProducts(array $args, AssistantContext $ctx): array
    {
        $page = $this->search->search([
            'category' => null, 'brand' => null, 'q' => $args['query'], 'sort' => null, 'featured' => false,
            'on_sale' => false, 'in_stock' => (bool) ($args['in_stock'] ?? false), 'min_price' => null,
            'max_price' => $args['max_price'] ?? null, 'filters' => [], 'page' => 1, 'per_page' => self::MAX_RESULTS,
        ]);

        $items = [];
        foreach ($page->items() as $product) {
            $card = $this->presenter->card($product);
            $this->remember($product, $ctx);
            $items[] = [...$this->brief($product, $card), 'resumen' => Untrusted::text($product->short_description, 200)];
        }

        return ['total_encontrados' => $page->total(), 'productos' => $items];
    }

    private function getProduct(string $slug, AssistantContext $ctx): array
    {
        $product = $this->find($slug);
        if (! $product) {
            return ['error' => 'No existe un producto publicado con ese identificador.'];
        }
        $detail = $this->presenter->detail($product);
        $this->remember($product, $ctx);

        return [
            ...$this->brief($product, $detail),
            'descripcion_corta' => Untrusted::text($product->short_description, 300),
            'descripcion' => Untrusted::text($product->description, 1200),
            'especificaciones' => array_map(fn ($s) => ['nombre' => Untrusted::text($s['name'], 60), 'valor' => Untrusted::text((string) $s['value'], 120)], array_slice($detail['specifications'], 0, 20)),
            'variantes' => $this->variants($detail),
            'iva' => $detail['tax']['label'],
        ];
    }

    private function variants(array $detail): array
    {
        $labels = ['in_stock' => 'Con stock', 'low_stock' => 'Pocas unidades', 'backorder' => 'Por encargo', 'out_of_stock' => 'Agotado'];

        return array_map(fn ($v) => [
            'opciones' => array_map(fn ($o) => Untrusted::text((string) $o, 40), $v['options']),
            'precio_clp' => $v['price']['amount'] ?? null,
            'disponibilidad' => $labels[$v['stock']['availability']] ?? 'Sin información',
        ], array_slice($detail['variants'], 0, 30));
    }

    private function availability(string $slug): array
    {
        $product = $this->find($slug);
        if (! $product) {
            return ['error' => 'No existe un producto publicado con ese identificador.'];
        }

        return ['nombre' => Untrusted::text($product->name, 160), 'variantes' => $this->variants($this->presenter->detail($product))];
    }

    private function compare(array $slugs, AssistantContext $ctx): array
    {
        $out = [];
        foreach (array_unique($slugs) as $slug) {
            $product = $this->find($slug);
            if (! $product) {
                $out[] = ['slug' => $slug, 'error' => 'No encontrado'];

                continue;
            }
            $detail = $this->presenter->detail($product);
            $this->remember($product, $ctx);
            $out[] = [
                ...$this->brief($product, $detail),
                'especificaciones' => array_map(fn ($s) => ['nombre' => Untrusted::text($s['name'], 60), 'valor' => Untrusted::text((string) $s['value'], 120)], array_slice($detail['specifications'], 0, 12)),
            ];
        }

        return ['productos' => $out];
    }

    private function sizeGuide(?string $slug, AiSetting $settings): array
    {
        $guide = Untrusted::text($settings->knowledge['size_guide'] ?? null, 2000);
        $result = ['guia_de_la_tienda' => $guide !== '' ? $guide : 'La tienda no ha publicado una guía de tallas.'];
        if ($slug && ($product = $this->find($slug))) {
            $detail = $this->presenter->detail($product);
            $result['producto'] = Untrusted::text($product->name, 160);
            $result['opciones_disponibles'] = array_map(
                fn ($o) => ['nombre' => $o['name'] ?? $o['code'] ?? '', 'valores' => array_map(fn ($v) => Untrusted::text((string) ($v['label'] ?? $v['value'] ?? ''), 40), $o['values'] ?? [])],
                $detail['options'],
            );
            $result['medidas'] = collect($detail['specifications'])
                ->filter(fn ($s) => Str::contains(Str::lower($s['name']), ['talla', 'medida', 'largo', 'ancho', 'alto', 'tamaño', 'dimension', 'dimensión', 'peso']))
                ->map(fn ($s) => ['nombre' => Untrusted::text($s['name'], 60), 'valor' => Untrusted::text((string) $s['value'], 120)])
                ->values()->all();
        }

        return $result;
    }

    private function shippingQuote(array $args): array
    {
        $needle = Str::lower(Str::ascii(trim($args['region'])));
        $region = Region::query()->where('is_enabled', true)->get()->first(function (Region $r) use ($needle) {
            $name = Str::lower(Str::ascii($r->name));

            return $needle === Str::lower((string) $r->roman) || $needle === Str::lower((string) $r->code)
                || Str::contains($name, $needle) || Str::contains($needle, $name);
        });
        if (! $region) {
            return ['error' => 'No reconozco esa región. Pide al cliente el nombre de su región en Chile.'];
        }

        $quantity = (int) ($args['quantity'] ?? 1);
        $subtotal = 0;
        $note = 'Calculado para un paquete de 1 kg; el valor final se ve en el checkout.';
        $package = ShippingPackage::manual(1000, quantity: 1);
        if (! empty($args['slug']) && ($product = $this->find($args['slug']))) {
            $variant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
            if ($variant instanceof ProductVariant) {
                $package = ShippingPackage::fromLines([['variant_id' => $variant->id, 'quantity' => $quantity]]);
                $subtotal = (int) ($this->presenter->price($variant->priceIn('CLP'))['amount'] ?? 0) * $quantity;
                $note = 'Calculado para '.$quantity.' unidad(es) de '.Untrusted::text($product->name, 120).'; el valor final se ve en el checkout.';
            }
        }

        $options = $this->rates->quote($region->id, $args['commune'] ?? null, $subtotal, $package)->map(fn ($o) => [
            'metodo' => Untrusted::text($o['name'], 80),
            'tipo' => $o['type'] === 'pickup' ? 'Retiro' : 'Despacho',
            'precio_clp' => $o['amount'],
            'dias_estimados' => $o['estimated_days'],
            'gratis_desde_clp' => $o['free_over'],
        ])->values()->all();

        return ['region' => $region->name, 'comuna' => $args['commune'] ?? null, 'opciones' => $options, 'nota' => $options ? $note : 'No hay métodos de envío disponibles para ese destino.'];
    }

    private function paymentMethods(): array
    {
        return ['medios' => array_map(fn ($m) => ['nombre' => $m['name'], 'detalle' => Untrusted::text($m['description'] ?? '', 200)], $this->payments->methods())];
    }

    private function policies(AiSetting $settings): array
    {
        $k = $settings->knowledge ?? [];
        $out = [];
        foreach (['shipping_policy' => 'envios', 'returns_policy' => 'cambios_y_devoluciones', 'faq' => 'preguntas_frecuentes'] as $key => $label) {
            $text = Untrusted::text($k[$key] ?? null, 2500);
            $out[$label] = $text !== '' ? $text : 'La tienda no ha publicado esta información.';
        }

        return $out;
    }

    /** Solo pedidos del propio comprador: por su sesión o por el enlace privado del pedido que abrió. */
    private function orderStatus(?string $number, AssistantContext $ctx): array
    {
        $order = null;
        if ($ctx->orderToken) {
            $order = OrderTokens::find($ctx->orderToken);
        }
        if (! $order && $ctx->customer) {
            $query = Order::query()->where('customer_id', $ctx->customer->id);
            $order = $number ? $query->where('number', $number)->first() : $query->latest('id')->first();
        }
        if (! $order || ($number && $order->number !== $number && ! $ctx->customer)) {
            return ['error' => $ctx->customer || $ctx->orderToken
                ? 'No encontré ese pedido entre los pedidos de este cliente.'
                : 'Para revisar un pedido, el cliente debe iniciar sesión o abrir el enlace de seguimiento que recibió por correo.'];
        }
        $order->loadMissing(['items', 'shipments']);

        return [
            'numero' => $order->number,
            'fecha' => $order->placed_at?->timezone(config('flux.display_timezone'))->format('d-m-Y'),
            'estado' => Order::STATUSES[$order->status] ?? $order->status,
            'pago' => Order::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status,
            'despacho' => Order::FULFILLMENT_STATUSES[$order->fulfillment_status] ?? $order->fulfillment_status,
            'total_clp' => $order->grand_total,
            'productos' => $order->items->map(fn ($i) => ['nombre' => Untrusted::text($i->product_name, 120), 'cantidad' => $i->quantity])->all(),
            'envios' => $order->shipments->map(fn ($s) => [
                'estado' => $s->statusLabel(), 'transportista' => $s->carrier_name, 'seguimiento' => $s->tracking_number,
            ])->all(),
        ];
    }

    private function handoff(AssistantContext $ctx): array
    {
        $ctx->handoff = true;
        $ctx->conversation->forceFill(['handoff_requested_at' => now()])->save();
        $business = $this->settings->group('business');
        $wa = $this->whatsapp->public();

        return [
            'derivado' => true,
            'whatsapp' => $wa ? 'https://wa.me/'.$wa['phone'] : null,
            'correo' => $business['contact_email'] ?? null,
            'telefono' => $business['contact_phone'] ?? null,
            'indicacion' => 'Dile al cliente que puede escribir por estos canales y que una persona del equipo lo atenderá.',
        ];
    }
}
