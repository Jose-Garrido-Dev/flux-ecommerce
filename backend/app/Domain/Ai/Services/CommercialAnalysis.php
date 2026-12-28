<?php

namespace App\Domain\Ai\Services;

use App\Domain\Finance\Services\SalesMetrics;
use App\Domain\Finance\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Análisis comercial calculado con los datos reales de la tienda (no usa IA):
 * baja rotación, cambios de demanda, problemas de inventario, productos que se compran juntos,
 * candidatos a promoción y tendencia por categoría. Solo cifras agregadas, sin datos de clientes.
 */
class CommercialAnalysis
{
    public const DAYS = [30 => 'Últimos 30 días', 60 => 'Últimos 60 días', 90 => 'Últimos 90 días'];

    public const COVERAGE_ALERT_DAYS = 14;

    /** @return array<string, mixed> */
    public function build(int $days = 30): array
    {
        $days = array_key_exists($days, self::DAYS) ? $days : 30;
        $end = Period::now()->startOfDay()->addDay();
        $current = [$end->subDays($days)->utc(), $end->utc()];
        $previous = [$end->subDays($days * 2)->utc(), $end->subDays($days)->utc()];

        $products = DB::table('products')->where('status', 'active')->pluck('name', 'id');
        $sold = $this->unitsByProduct(...$current);
        $soldBefore = $this->unitsByProduct(...$previous);
        $lastSale = $this->lastSaleByProduct();
        $stock = $this->stockByProduct();

        $rows = $products->map(fn ($name, $id) => [
            'id' => $id,
            'name' => $name,
            'units' => (int) ($sold[$id]->units ?? 0),
            'revenue' => (int) ($sold[$id]->amount ?? 0),
            'units_before' => (int) ($soldBefore[$id]->units ?? 0),
            'tracked' => isset($stock[$id]),
            'on_hand' => (int) ($stock[$id]->on_hand ?? 0),
            'available' => (int) (($stock[$id]->on_hand ?? 0) - ($stock[$id]->reserved ?? 0)),
            'stock_value' => (int) ($stock[$id]->value ?? 0),
            'without_cost' => (int) ($stock[$id]->without_cost ?? 0),
            'last_sale' => $lastSale[$id] ?? null,
            'margin_pct' => $this->marginPct($sold[$id] ?? null),
        ])->values();

        return [
            'days' => $days,
            'period_label' => self::DAYS[$days],
            'from' => $end->subDays($days)->toDateString(),
            'to' => $end->subDay()->toDateString(),
            'low_rotation' => $this->lowRotation($rows),
            'demand_up' => $this->demand($rows, true),
            'demand_down' => $this->demand($rows, false),
            'inventory' => $this->inventoryProblems($rows, $days),
            'complementary' => $this->complementary(),
            'promotion_candidates' => $this->promotionCandidates($rows),
            'categories' => $this->categories(...[...$current, ...$previous]),
        ];
    }

    private function confirmed(): Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->whereIn('orders.payment_status', SalesMetrics::CONFIRMED);
    }

    private function unitsByProduct($from, $to): Collection
    {
        return $this->confirmed()
            ->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to)
            ->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id as product_id, sum(order_items.quantity) as units, '
                .'sum(order_items.line_total - order_items.discount_amount) as amount, '
                .'sum(case when order_items.unit_cost is null then 0 else order_items.unit_cost * order_items.quantity end) as cost, '
                .'sum(case when order_items.unit_cost is null then 1 else 0 end) as lines_without_cost')
            ->get()->keyBy('product_id');
    }

    private function lastSaleByProduct(): Collection
    {
        return $this->confirmed()->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id as product_id, max(orders.paid_at) as last_paid')
            ->pluck('last_paid', 'product_id')
            ->map(fn ($v) => $v ? CarbonImmutable::parse($v, 'UTC')->timezone(Period::timezone())->toDateString() : null);
    }

    private function stockByProduct(): Collection
    {
        return DB::table('inventory_levels')
            ->join('product_variants', 'product_variants.id', '=', 'inventory_levels.variant_id')
            ->join('inventory_items', 'inventory_items.variant_id', '=', 'product_variants.id')
            ->leftJoin('variant_prices', fn ($j) => $j->on('variant_prices.variant_id', '=', 'product_variants.id')->where('variant_prices.currency', 'CLP'))
            ->where('inventory_items.track_stock', true)
            ->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id as product_id, sum(inventory_levels.on_hand) as on_hand, sum(inventory_levels.reserved) as reserved, '
                .'sum(inventory_levels.on_hand * coalesce(variant_prices.cost_amount, 0)) as value, '
                .'sum(case when variant_prices.cost_amount is null and inventory_levels.on_hand > 0 then 1 else 0 end) as without_cost')
            ->get()->keyBy('product_id');
    }

    /** Margen bruto % de lo vendido (precio neto de IVA menos costo), solo si todas las líneas tienen costo. */
    private function marginPct(?object $sale): ?int
    {
        if (! $sale || (int) $sale->lines_without_cost > 0 || (int) $sale->amount <= 0) {
            return null;
        }
        $net = (int) $sale->amount / 1.19;

        return (int) round(($net - (int) $sale->cost) * 100 / $net);
    }

    private function lowRotation(Collection $rows): array
    {
        return $rows->filter(fn ($r) => $r['tracked'] && $r['available'] > 0 && $r['units'] === 0)
            ->sortByDesc(fn ($r) => [$r['stock_value'], $r['available']])
            ->take(15)
            ->map(fn ($r) => [
                'producto' => $r['name'], 'stock' => $r['available'], 'valor_stock' => $r['stock_value'],
                'ultima_venta' => $r['last_sale'], 'vendidas_periodo_anterior' => $r['units_before'],
            ])->values()->all();
    }

    private function demand(Collection $rows, bool $up): array
    {
        return $rows->filter(fn ($r) => $r['units'] + $r['units_before'] >= 3 && $r['units'] !== $r['units_before'])
            ->filter(fn ($r) => $up ? $r['units'] > $r['units_before'] : $r['units'] < $r['units_before'])
            ->map(fn ($r) => [
                'producto' => $r['name'], 'unidades' => $r['units'], 'unidades_antes' => $r['units_before'],
                'cambio_pct' => $r['units_before'] > 0 ? (int) round(($r['units'] - $r['units_before']) * 100 / $r['units_before']) : null,
            ])
            ->sortBy(fn ($r) => $up ? -($r['unidades'] - $r['unidades_antes']) : $r['unidades'] - $r['unidades_antes'])
            ->take(10)->values()->all();
    }

    private function inventoryProblems(Collection $rows, int $days): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (! $r['tracked']) {
                continue;
            }
            $perDay = $r['units'] / $days;
            if ($r['available'] <= 0 && $r['units'] > 0) {
                $out[] = ['producto' => $r['name'], 'problema' => 'Agotado y con ventas recientes', 'detalle' => $r['units'].' vendidas en el período'];
            } elseif ($perDay > 0 && $r['available'] / $perDay < self::COVERAGE_ALERT_DAYS) {
                $out[] = ['producto' => $r['name'], 'problema' => 'Stock para pocos días', 'detalle' => 'Alcanza para unos '.max(1, (int) floor($r['available'] / $perDay)).' días al ritmo actual'];
            }
            if ($r['without_cost'] > 0) {
                $out[] = ['producto' => $r['name'], 'problema' => 'Variantes con stock sin costo registrado', 'detalle' => 'No se puede calcular su margen ni valorizar el stock'];
            }
        }

        return array_slice($out, 0, 25);
    }

    /** Pares de productos comprados en el mismo pedido (últimos 180 días, al menos 2 veces). */
    private function complementary(): array
    {
        $since = Period::now()->subDays(180)->utc();
        $lines = $this->confirmed()->where('orders.paid_at', '>=', $since)
            ->select(['orders.id as order_id', 'product_variants.product_id'])->distinct()->get()
            ->groupBy('order_id');

        $pairs = [];
        foreach ($lines as $items) {
            $ids = $items->pluck('product_id')->unique()->sort()->values()->all();
            if (count($ids) < 2 || count($ids) > 20) {
                continue;
            }
            foreach ($ids as $i => $a) {
                foreach (array_slice($ids, $i + 1) as $b) {
                    $pairs["{$a}-{$b}"] = ($pairs["{$a}-{$b}"] ?? 0) + 1;
                }
            }
        }
        arsort($pairs);
        $pairs = array_filter(array_slice($pairs, 0, 10, true), fn ($n) => $n >= 2);
        $names = DB::table('products')->whereIn('id', collect(array_keys($pairs))->flatMap(fn ($k) => explode('-', $k))->unique())->pluck('name', 'id');

        return collect($pairs)->map(function ($n, $key) use ($names) {
            [$a, $b] = explode('-', $key);

            return ['producto_a' => $names[$a] ?? '—', 'producto_b' => $names[$b] ?? '—', 'pedidos_juntos' => $n];
        })->values()->all();
    }

    /** Regla simple: sin ventas en el período, stock valorizado y margen histórico conocido de al menos 30 %. */
    private function promotionCandidates(Collection $rows): array
    {
        $margins = $this->unitsByProduct(Period::now()->subDays(365)->utc(), Period::now()->utc());

        return $rows->filter(fn ($r) => $r['tracked'] && $r['available'] >= 3 && $r['units'] === 0 && $r['stock_value'] > 0)
            ->map(fn ($r) => [...$r, 'margin_year' => $this->marginPct($margins[$r['id']] ?? null)])
            ->filter(fn ($r) => $r['margin_year'] !== null && $r['margin_year'] >= 30)
            ->sortByDesc('stock_value')->take(10)
            ->map(fn ($r) => [
                'producto' => $r['name'], 'stock' => $r['available'], 'valor_stock' => $r['stock_value'], 'margen_ultimo_anio_pct' => $r['margin_year'],
                'motivo' => 'Sin ventas en el período, con stock y margen suficiente para un descuento moderado.',
            ])->values()->all();
    }

    private function categories($from, $to, $prevFrom, $prevTo): array
    {
        $sum = fn ($a, $b) => $this->confirmed()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.primary_category_id')
            ->where('orders.paid_at', '>=', $a)->where('orders.paid_at', '<', $b)
            ->groupBy('categories.name')
            ->selectRaw("coalesce(categories.name, 'Sin categoría') as name, sum(order_items.quantity) as units")
            ->pluck('units', 'name');
        $now = $sum($from, $to);
        $before = $sum($prevFrom, $prevTo);

        return $now->keys()->merge($before->keys())->unique()->map(fn ($name) => [
            'categoria' => $name, 'unidades' => (int) ($now[$name] ?? 0), 'unidades_antes' => (int) ($before[$name] ?? 0),
        ])->sortByDesc('unidades')->take(12)->values()->all();
    }
}
