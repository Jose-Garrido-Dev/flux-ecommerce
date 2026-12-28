<?php

namespace App\Domain\Finance\Reports;

use App\Domain\Finance\Models\OperatingCost;
use App\Domain\Finance\Services\FinanceSettings;
use App\Domain\Finance\Services\SalesMetrics;
use App\Domain\Finance\Support\Period;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Shipping\Models\Shipment;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Informes de finanzas (17.3). Cada informe define sus columnas y entrega filas con valores ya calculados
 * (montos en pesos enteros). El mismo informe sirve para la vista previa, CSV, Excel y PDF.
 *
 * Tipos de columna: text, int, money, percent, date.
 */
class ReportCatalog
{
    public const REPORTS = [
        'sales_by_period' => ['label' => 'Ventas por período', 'period' => true, 'totals' => true,
            'description' => 'Pedidos con pago confirmado, por día (rangos de hasta 62 días) o por mes. Los reembolsos descuentan del día en que se vendió el pedido.'],
        'sales_by_category' => ['label' => 'Ventas por categoría', 'period' => true, 'totals' => true,
            'description' => 'Según la categoría principal del producto. Montos con IVA, después de descuentos y antes de reembolsos.'],
        'sales_by_product' => ['label' => 'Ventas por producto', 'period' => true, 'totals' => true,
            'description' => 'Unidades y montos por SKU vendido. Antes de reembolsos.'],
        'sales_by_brand' => ['label' => 'Ventas por marca', 'period' => true, 'totals' => true,
            'description' => 'Según la marca del producto. Montos con IVA, después de descuentos y antes de reembolsos.'],
        'margins' => ['label' => 'Márgenes por producto', 'period' => true, 'totals' => true,
            'description' => 'Venta neta (sin IVA) menos el costo guardado en cada línea del pedido. Las líneas sin costo registrado se marcan.'],
        'costs' => ['label' => 'Costos', 'period' => true, 'totals' => true,
            'description' => 'Costo de productos vendidos, despachos, comisiones estimadas, embalaje y otros costos operativos. Sin IVA.'],
        'vat' => ['label' => 'IVA', 'period' => true, 'totals' => true,
            'description' => 'IVA incluido en las ventas confirmadas, por mes, menos el IVA de lo reembolsado. Es una estimación de gestión: no reemplaza el registro de ventas del SII.'],
        'refunds' => ['label' => 'Reembolsos', 'period' => true, 'totals' => true,
            'description' => 'Reembolsos registrados en el período (por fecha del reembolso), con su resultado.'],
        'payments' => ['label' => 'Conciliación de pagos', 'period' => true, 'totals' => true,
            'description' => 'Pagos confirmados en el período con sus referencias, para comparar con la cartola del banco o el informe de la pasarela.'],
        'inventory_valuation' => ['label' => 'Inventario valorizado', 'period' => false, 'totals' => true,
            'description' => 'Stock físico de hoy por bodega multiplicado por el costo actual de cada variante. Solo variantes con control de stock.'],
    ];

    /** Filas máximas en PDF: para más, usar Excel o CSV. */
    public const PDF_MAX_ROWS = 2000;

    public function __construct(
        private readonly SalesMetrics $metrics,
        private readonly FinanceSettings $finance,
    ) {}

    public static function label(string $report): string
    {
        return self::REPORTS[$report]['label'] ?? $report;
    }

    /** @return array<string, string> encabezado → tipo */
    public function columns(string $report): array
    {
        return match ($report) {
            'sales_by_period' => ['Período' => 'text', 'Pedidos' => 'int', 'Ventas brutas' => 'money', 'Descuentos' => 'money',
                'Reembolsos' => 'money', 'Ingresos' => 'money', 'IVA' => 'money', 'Ventas netas' => 'money'],
            'sales_by_category' => ['Categoría' => 'text', 'Unidades' => 'int', 'Ventas con IVA' => 'money', 'Ventas netas' => 'money'],
            'sales_by_product' => ['SKU' => 'text', 'Producto' => 'text', 'Unidades' => 'int', 'Ventas con IVA' => 'money', 'Ventas netas' => 'money'],
            'sales_by_brand' => ['Marca' => 'text', 'Unidades' => 'int', 'Ventas con IVA' => 'money', 'Ventas netas' => 'money'],
            'margins' => ['SKU' => 'text', 'Producto' => 'text', 'Unidades' => 'int', 'Ventas netas' => 'money', 'Costo' => 'money',
                'Margen' => 'money', 'Margen %' => 'percent', 'Líneas sin costo' => 'int'],
            'costs' => ['Fecha' => 'date', 'Tipo' => 'text', 'Detalle' => 'text', 'Monto' => 'money'],
            'vat' => ['Mes' => 'text', 'IVA de ventas' => 'money', 'IVA de reembolsos' => 'money', 'IVA neto' => 'money', 'Base neta' => 'money'],
            'refunds' => ['Fecha' => 'date', 'Pedido' => 'text', 'Medio de pago' => 'text', 'Motivo' => 'text', 'Resultado' => 'text',
                'Stock repuesto' => 'text', 'Monto' => 'money'],
            'payments' => ['Fecha de confirmación' => 'date', 'Pedido' => 'text', 'Medio de pago' => 'text', 'Orden en pasarela' => 'text',
                'Código de autorización' => 'text', 'Referencia' => 'text', 'Estado del pedido' => 'text', 'Monto' => 'money', 'Reembolsado' => 'money'],
            'inventory_valuation' => ['SKU' => 'text', 'Producto' => 'text', 'Variante' => 'text', 'Bodega' => 'text', 'Stock físico' => 'int',
                'Costo unitario' => 'money', 'Valor' => 'money'],
            default => throw new InvalidArgumentException('Informe desconocido.'),
        };
    }

    /** @return Generator<int, list<string|int|float|null>> */
    public function rows(string $report, ?Period $period): Generator
    {
        if ((self::REPORTS[$report]['period'] ?? false) && ! $period) {
            throw new InvalidArgumentException('Este informe necesita un período.');
        }

        yield from match ($report) {
            'sales_by_period' => $this->salesByPeriod($period),
            'sales_by_category' => $this->salesBy($period, 'categories'),
            'sales_by_brand' => $this->salesBy($period, 'brands'),
            'sales_by_product' => $this->salesByProduct($period),
            'margins' => $this->margins($period),
            'costs' => $this->costs($period),
            'vat' => $this->vat($period),
            'refunds' => $this->refunds($period),
            'payments' => $this->payments($period),
            'inventory_valuation' => $this->inventoryValuation(),
            default => throw new InvalidArgumentException('Informe desconocido.'),
        };
    }

    /** Totales de las columnas numéricas (no se suman porcentajes ni fechas). @param list<list<mixed>> $rows */
    public function totals(string $report, array $rows): ?array
    {
        if (! (self::REPORTS[$report]['totals'] ?? false) || $rows === []) {
            return null;
        }
        $types = array_values($this->columns($report));
        $totals = [];
        foreach ($types as $i => $type) {
            $totals[$i] = in_array($type, ['int', 'money'], true) ? array_sum(array_column($rows, $i)) : null;
        }
        $totals[0] = 'Total';
        if ($report === 'margins') {
            // Margen % del total, no la suma de porcentajes
            $totals[6] = $totals[3] > 0 ? round($totals[5] * 100 / $totals[3], 1) : null;
        }

        return $totals;
    }

    private function salesByPeriod(Period $period): Generator
    {
        $buckets = [];
        foreach ($period->buckets() as $key) {
            $buckets[$key] = [Period::bucketLabel($key), 0, 0, 0, 0, 0, 0, 0];
        }
        $this->metrics->confirmedOrders($period)
            ->select(['id', 'paid_at', 'grand_total', 'discount_total', 'tax_total', 'refunded_total'])
            ->lazyById(500)->each(function (Order $o) use (&$buckets, $period) {
                $key = $period->bucketOf($o->paid_at);
                if (! isset($buckets[$key])) {
                    return;
                }
                $refundTax = $o->grand_total > 0 ? intdiv($o->refunded_total * $o->tax_total + intdiv($o->grand_total, 2), $o->grand_total) : 0;
                $revenue = $o->grand_total - $o->refunded_total;
                $tax = $o->tax_total - $refundTax;
                $b = &$buckets[$key];
                $b[1]++;
                $b[2] += $o->grand_total;
                $b[3] += $o->discount_total;
                $b[4] += $o->refunded_total;
                $b[5] += $revenue;
                $b[6] += $tax;
                $b[7] += $revenue - $tax;
            });

        foreach ($buckets as $row) {
            yield $row;
        }
    }

    private function lines(Period $period)
    {
        return OrderItem::query()->toBase()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.payment_status', SalesMetrics::CONFIRMED)
            ->where('orders.paid_at', '>=', $period->startUtc())->where('orders.paid_at', '<', $period->endUtc());
    }

    private function salesBy(Period $period, string $table): Generator
    {
        $column = $table === 'categories' ? 'products.primary_category_id' : 'products.brand_id';
        $empty = $table === 'categories' ? 'Sin categoría' : 'Sin marca';
        $rows = $this->lines($period)
            ->leftJoin('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->leftJoin('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin($table, "{$table}.id", '=', $column)
            ->groupBy("{$table}.id", "{$table}.name")
            ->selectRaw("{$table}.name as label, sum(order_items.quantity) as units,
                sum(order_items.line_total - order_items.discount_amount) as amount, sum(order_items.tax_amount) as tax")
            ->orderByDesc('amount')->get();

        foreach ($rows as $r) {
            yield [$r->label ?? $empty, (int) $r->units, (int) $r->amount, (int) $r->amount - (int) $r->tax];
        }
    }

    private function salesByProduct(Period $period): Generator
    {
        $rows = $this->lines($period)
            ->groupBy('order_items.sku', 'order_items.product_name')
            ->selectRaw('order_items.sku as sku, order_items.product_name as name, sum(order_items.quantity) as units,
                sum(order_items.line_total - order_items.discount_amount) as amount, sum(order_items.tax_amount) as tax')
            ->orderByDesc('units')->orderBy('order_items.sku')->cursor();

        foreach ($rows as $r) {
            yield [$r->sku, $r->name, (int) $r->units, (int) $r->amount, (int) $r->amount - (int) $r->tax];
        }
    }

    private function margins(Period $period): Generator
    {
        $rows = $this->lines($period)
            ->groupBy('order_items.sku', 'order_items.product_name')
            ->selectRaw('order_items.sku as sku, order_items.product_name as name, sum(order_items.quantity) as units,
                sum(order_items.line_total - order_items.discount_amount - order_items.tax_amount) as net,
                sum(case when order_items.unit_cost is not null then order_items.unit_cost * order_items.quantity else 0 end) as cost,
                sum(case when order_items.unit_cost is null then 1 else 0 end) as missing')
            ->get()
            ->map(fn ($r) => [$r->sku, $r->name, (int) $r->units, (int) $r->net, (int) $r->cost, (int) $r->net - (int) $r->cost,
                (int) $r->net > 0 ? round(((int) $r->net - (int) $r->cost) * 100 / (int) $r->net, 1) : null, (int) $r->missing])
            ->sortByDesc(fn ($row) => $row[5]);

        foreach ($rows as $row) {
            yield $row;
        }
    }

    private function costs(Period $period): Generator
    {
        $date = fn ($d) => $d ? CarbonImmutable::parse($d)->setTimezone(Period::timezone())->format('Y-m-d') : null;
        [$cogs, $missing] = $this->metrics->costOfGoods($period);
        $last = $period->end->subDay()->format('Y-m-d');
        yield [$last, 'Costo de productos', 'Productos vendidos en el período'.($missing ? " ({$missing} líneas sin costo registrado)" : ''), $cogs];

        $orderIds = $this->metrics->confirmedOrders($period)->select('id');
        foreach (Shipment::query()->with('order:id,number')->whereIn('order_id', $orderIds)->whereNotNull('cost_amount')->lazyById(500) as $s) {
            yield [$date($s->shipped_at ?? $s->created_at), 'Despacho', $s->carrier_name.' · pedido '.$s->order?->number.($s->tracking_number ? ' · '.$s->tracking_number : ''), (int) $s->cost_amount];
        }

        foreach ($this->metrics->byPaymentMethod($period) as $m) {
            $amount = $this->finance->commissionFor($m['code'], $m['amount'], $m['orders']);
            yield [$last, 'Comisión de pago (estimada)', $m['label'].' · '.$m['orders'].' pedidos', $amount];
        }

        $chargeable = $this->metrics->confirmedOrders($period)->where('payment_status', '!=', 'refunded')->count();
        if ($perOrder = $this->finance->packagingPerOrder()) {
            yield [$last, 'Embalaje (estimado)', $chargeable.' pedidos × $'.number_format($perOrder, 0, ',', '.'), $perOrder * $chargeable];
        }

        $costs = OperatingCost::query()->where('incurred_on', '>=', $period->start->toDateString())
            ->where('incurred_on', '<', $period->end->toDateString())->orderBy('incurred_on')->orderBy('id')->cursor();
        foreach ($costs as $c) {
            yield [$c->incurred_on->format('Y-m-d'), OperatingCost::CATEGORIES[$c->category] ?? $c->category, $c->description, $c->amount];
        }
    }

    private function vat(Period $period): Generator
    {
        $months = [];
        $cursor = $period->start->startOfMonth();
        while ($cursor < $period->end) {
            $months[$cursor->format('Y-m')] = [Period::bucketLabel($cursor->format('Y-m')), 0, 0, 0, 0];
            $cursor = $cursor->addMonthNoOverflow();
        }
        $this->metrics->confirmedOrders($period)->select(['id', 'paid_at', 'grand_total', 'tax_total', 'refunded_total'])
            ->lazyById(500)->each(function (Order $o) use (&$months) {
                $key = CarbonImmutable::instance($o->paid_at)->setTimezone(Period::timezone())->format('Y-m');
                if (! isset($months[$key])) {
                    return;
                }
                $refundTax = $o->grand_total > 0 ? intdiv($o->refunded_total * $o->tax_total + intdiv($o->grand_total, 2), $o->grand_total) : 0;
                $m = &$months[$key];
                $m[1] += $o->tax_total;
                $m[2] += $refundTax;
                $m[3] += $o->tax_total - $refundTax;
                $m[4] += ($o->grand_total - $o->refunded_total) - ($o->tax_total - $refundTax);
            });

        foreach ($months as $row) {
            yield $row;
        }
    }

    private function refunds(Period $period): Generator
    {
        $rows = Refund::query()->with(['order:id,number', 'payment:id,method_code'])
            ->where('created_at', '>=', $period->startUtc())->where('created_at', '<', $period->endUtc())
            ->orderBy('created_at')->orderBy('id')->get();
        foreach ($rows as $r) {
            yield [
                $r->created_at->setTimezone(Period::timezone())->format('Y-m-d'), (string) $r->order?->number,
                Payment::METHODS[$r->payment?->method_code] ?? (string) $r->payment?->method_code, $r->reason,
                $r->status === 'completed' ? 'Completado' : 'Fallido', $r->restocked ? 'Sí' : 'No',
                $r->status === 'completed' ? (int) $r->amount : 0,
            ];
        }
    }

    private function payments(Period $period): Generator
    {
        $rows = Payment::query()->with('order:id,number,status')
            ->whereNotNull('confirmed_at')
            ->where('confirmed_at', '>=', $period->startUtc())->where('confirmed_at', '<', $period->endUtc())
            ->orderBy('confirmed_at')->orderBy('id')->lazy(500);
        foreach ($rows as $p) {
            yield [
                $p->confirmed_at->setTimezone(Period::timezone())->format('Y-m-d'), (string) $p->order?->number,
                Payment::METHODS[$p->method_code] ?? $p->method_code, $p->gateway_order, $p->authorization_code, $p->reference,
                Order::STATUSES[$p->order?->status] ?? '', (int) $p->amount, (int) $p->refunded_amount,
            ];
        }
    }

    private function inventoryValuation(): Generator
    {
        $rows = DB::table('inventory_levels')
            ->join('product_variants', 'product_variants.id', '=', 'inventory_levels.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->join('inventory_items', 'inventory_items.variant_id', '=', 'product_variants.id')
            ->join('warehouses', 'warehouses.id', '=', 'inventory_levels.warehouse_id')
            ->leftJoin('variant_prices', fn ($j) => $j->on('variant_prices.variant_id', '=', 'product_variants.id')->where('variant_prices.currency', 'CLP'))
            ->where('inventory_items.track_stock', true)
            ->where('inventory_levels.on_hand', '>', 0)
            ->orderBy('product_variants.sku')->orderBy('warehouses.name')
            ->select(['product_variants.id as variant_id', 'product_variants.sku', 'products.name as product', 'warehouses.name as warehouse',
                'inventory_levels.on_hand', 'variant_prices.cost_amount'])
            ->get();

        $labels = DB::table('variant_attribute_values')
            ->join('attribute_values', 'attribute_values.id', '=', 'variant_attribute_values.attribute_value_id')
            ->whereIn('variant_attribute_values.variant_id', $rows->pluck('variant_id')->unique())
            ->orderBy('attribute_values.id')
            ->get(['variant_attribute_values.variant_id', 'attribute_values.label'])
            ->groupBy('variant_id')->map(fn ($g) => $g->pluck('label')->implode(' / '));

        foreach ($rows as $r) {
            $cost = $r->cost_amount !== null ? (int) $r->cost_amount : null;
            yield [$r->sku, $r->product, $labels[$r->variant_id] ?? '', $r->warehouse, (int) $r->on_hand, $cost, $cost !== null ? $cost * (int) $r->on_hand : null];
        }
    }
}
