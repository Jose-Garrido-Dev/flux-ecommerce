<?php

namespace App\Domain\Finance\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Customers\Models\Customer;
use App\Domain\Finance\Support\Period;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cifras de ventas del tablero (módulo 1) y del panel financiero (módulo 17), calculadas sobre los pedidos reales.
 *
 * Reglas (las mismas que explica el manual y que se ven al pasar el cursor por cada tarjeta):
 * - Venta confirmada: pedido con pago confirmado (payment_status paid, partially_refunded o refunded).
 *   Pedidos pendientes, vencidos o anulados nunca cuentan como ingreso.
 * - Las cifras se agrupan por la fecha en que se confirmó el pago (paid_at), en la hora de Chile.
 * - Un reembolso descuenta del período en que se vendió el pedido.
 * - Ingresos = ventas brutas (total cobrado, con IVA y envío) − reembolsos.
 * - Ventas netas = ingresos − IVA (el IVA no es de la tienda).
 * - Costo de productos = costo unitario guardado en cada línea × cantidad; los pedidos reembolsados por completo no suman costo.
 */
class SalesMetrics
{
    public const CONFIRMED = ['paid', 'partially_refunded', 'refunded'];

    /** Mínimo de carritos del período para mostrar el embudo (con menos, los porcentajes engañan). */
    public const FUNNEL_MIN_CARTS = 20;

    /** @return Builder<Order> pedidos con pago confirmado en el período */
    public function confirmedOrders(Period $period): Builder
    {
        return Order::query()
            ->whereIn('payment_status', self::CONFIRMED)
            ->where('paid_at', '>=', $period->startUtc())
            ->where('paid_at', '<', $period->endUtc());
    }

    /**
     * @return array{orders: int, gross: int, discounts: int, tax: int, shipping: int, refunds: int, refund_tax: int,
     *               revenue: int, net_tax: int, net_revenue: int, average_ticket: int, cogs: int, lines_without_cost: int,
     *               gross_margin_products: int}
     */
    public function summary(Period $period): array
    {
        $row = $this->confirmedOrders($period)->toBase()
            ->selectRaw('count(*) as orders, coalesce(sum(grand_total), 0) as gross, coalesce(sum(discount_total), 0) as discounts,
                coalesce(sum(tax_total), 0) as tax, coalesce(sum(shipping_total), 0) as shipping, coalesce(sum(refunded_total), 0) as refunds')
            ->first();

        $orders = (int) $row->orders;
        $gross = (int) $row->gross;
        $tax = (int) $row->tax;
        $refunds = (int) $row->refunds;

        // IVA incluido en lo reembolsado: proporcional al IVA de cada pedido
        $refundTax = 0;
        $this->confirmedOrders($period)->where('refunded_total', '>', 0)
            ->select(['id', 'grand_total', 'tax_total', 'refunded_total'])
            ->each(function (Order $o) use (&$refundTax) {
                $refundTax += $o->grand_total > 0 ? intdiv($o->refunded_total * $o->tax_total + intdiv($o->grand_total, 2), $o->grand_total) : 0;
            });

        $revenue = $gross - $refunds;
        $netTax = $tax - $refundTax;
        [$cogs, $missing] = $this->costOfGoods($period);

        return [
            'orders' => $orders,
            'gross' => $gross,
            'discounts' => (int) $row->discounts,
            'tax' => $tax,
            'shipping' => (int) $row->shipping,
            'refunds' => $refunds,
            'refund_tax' => $refundTax,
            'revenue' => $revenue,
            'net_tax' => $netTax,
            'net_revenue' => $revenue - $netTax,
            'average_ticket' => $orders > 0 ? (int) round($gross / $orders) : 0,
            'cogs' => $cogs,
            'lines_without_cost' => $missing,
            'gross_margin_products' => $revenue - $netTax - $cogs,
        ];
    }

    /** @return array{0: int, 1: int} [costo de productos, líneas sin costo registrado] */
    public function costOfGoods(Period $period): array
    {
        $orders = $this->confirmedOrders($period)->where('payment_status', '!=', 'refunded')->select('id');
        $row = OrderItem::query()->whereIn('order_id', $orders)->toBase()
            ->selectRaw('coalesce(sum(case when unit_cost is not null then unit_cost * quantity else 0 end), 0) as cogs,
                coalesce(sum(case when unit_cost is null then 1 else 0 end), 0) as missing')
            ->first();

        return [(int) $row->cogs, (int) $row->missing];
    }

    /** Variación porcentual con un decimal; null si el período anterior fue cero (no hay base para comparar). */
    public static function change(int|float $current, int|float $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return null;
        }

        return round(($current - $previous) * 100 / abs($previous), 1);
    }

    /**
     * Clientes que compraron en el período, por correo (incluye compras como invitado).
     * Nuevo = su primera compra confirmada cae en el período. Recurrente = ya había comprado antes.
     *
     * @return array{buyers: int, new: int, returning: int}
     */
    public function customers(Period $period): array
    {
        $emails = $this->confirmedOrders($period)->select('email');
        $buyers = (int) $this->confirmedOrders($period)->distinct()->count('email');
        $returning = (int) Order::query()->whereIn('payment_status', self::CONFIRMED)
            ->where('paid_at', '<', $period->startUtc())
            ->whereIn('email', $emails)->distinct()->count('email');

        return ['buyers' => $buyers, 'new' => $buyers - $returning, 'returning' => $returning];
    }

    /**
     * Estado de la operación. Pendientes, en preparación y despachados son la foto de ahora;
     * creados, entregados y cancelados son del período.
     *
     * @return array<string, int>
     */
    public function orderCounts(Period $period): array
    {
        $placed = fn () => Order::query()->where('placed_at', '>=', $period->startUtc())->where('placed_at', '<', $period->endUtc());

        return [
            'placed' => $placed()->count(),
            'pending_payment' => Order::query()->where('status', 'pending')->where('payment_status', 'pending')->count(),
            'preparing' => Order::query()->where('status', 'processing')->whereIn('fulfillment_status', ['unfulfilled', 'preparing'])->count(),
            'shipped' => Order::query()->where('status', 'processing')->whereIn('fulfillment_status', ['partially_shipped', 'shipped', 'ready_for_pickup'])->count(),
            'delivered' => $placed()->whereIn('fulfillment_status', ['delivered', 'picked_up'])->count(),
            'cancelled' => Order::query()->where('status', 'cancelled')
                ->where('cancelled_at', '>=', $period->startUtc())->where('cancelled_at', '<', $period->endUtc())->count(),
        ];
    }

    /** Carritos abandonados identificables: con productos, con correo o cliente, sin actividad entre 1 hora y 30 días. */
    public function abandonedCarts(): int
    {
        return Cart::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereNotNull('email')->orWhereNotNull('customer_id'))
            ->whereHas('items')
            ->where('last_activity_at', '<=', now()->subHour())
            ->where('last_activity_at', '>=', now()->subDays(30))
            ->count();
    }

    /** Ingresos (ventas − reembolsos) por día o por mes. @return array<string, int> clave de tramo → monto */
    public function revenueSeries(Period $period): array
    {
        $series = array_fill_keys($period->buckets(), 0);
        $this->confirmedOrders($period)->select(['id', 'paid_at', 'grand_total', 'refunded_total'])
            ->lazyById(500)->each(function (Order $o) use (&$series, $period) {
                $key = $period->bucketOf($o->paid_at);
                if (array_key_exists($key, $series)) {
                    $series[$key] += $o->grand_total - $o->refunded_total;
                }
            });

        return $series;
    }

    /** Ventas por categoría principal (líneas con IVA, después de descuentos, antes de reembolsos). @return list<array{label: string, amount: int, units: int}> */
    public function byCategory(Period $period, int $limit = 10): array
    {
        return OrderItem::query()->toBase()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->leftJoin('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.primary_category_id')
            ->whereIn('orders.payment_status', self::CONFIRMED)
            ->where('orders.paid_at', '>=', $period->startUtc())->where('orders.paid_at', '<', $period->endUtc())
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw('categories.name as label, sum(order_items.line_total - order_items.discount_amount) as amount, sum(order_items.quantity) as units')
            ->orderByDesc('amount')->limit($limit)->get()
            ->map(fn ($r) => ['label' => $r->label ?? 'Sin categoría', 'amount' => (int) $r->amount, 'units' => (int) $r->units])
            ->all();
    }

    /** @return list<array{label: string, orders: int, amount: int}> */
    public function byPaymentMethod(Period $period): array
    {
        return Payment::query()->toBase()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereNotNull('payments.confirmed_at')
            ->whereIn('orders.payment_status', self::CONFIRMED)
            ->where('orders.paid_at', '>=', $period->startUtc())->where('orders.paid_at', '<', $period->endUtc())
            ->groupBy('payments.method_code')
            ->selectRaw('payments.method_code as code, count(distinct payments.order_id) as orders, sum(payments.amount) as amount')
            ->orderByDesc('amount')->get()
            ->map(fn ($r) => ['label' => Payment::METHODS[$r->code] ?? $r->code, 'code' => $r->code, 'orders' => (int) $r->orders, 'amount' => (int) $r->amount])
            ->all();
    }

    /** @return list<array{label: string, orders: int, amount: int}> */
    public function byShippingMethod(Period $period): array
    {
        return DB::table('order_shipping_lines')
            ->join('orders', 'orders.id', '=', 'order_shipping_lines.order_id')
            ->whereIn('orders.payment_status', self::CONFIRMED)
            ->where('orders.paid_at', '>=', $period->startUtc())->where('orders.paid_at', '<', $period->endUtc())
            ->groupBy('order_shipping_lines.method_name')
            ->selectRaw('order_shipping_lines.method_name as label, count(*) as orders, sum(order_shipping_lines.amount) as amount')
            ->orderByDesc('orders')->get()
            ->map(fn ($r) => ['label' => $r->label, 'orders' => (int) $r->orders, 'amount' => (int) $r->amount])
            ->all();
    }

    /** Pedidos creados en el período por estado. @return array<string, int> etiqueta → cantidad */
    public function ordersByStatus(Period $period): array
    {
        $counts = Order::query()->toBase()
            ->where('placed_at', '>=', $period->startUtc())->where('placed_at', '<', $period->endUtc())
            ->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');

        $out = [];
        foreach (Order::STATUSES as $key => $label) {
            $out[$label] = (int) ($counts[$key] ?? 0);
        }

        return $out;
    }

    /** Regiones con más ventas (dirección de despacho; los retiros en tienda van aparte). @return list<array{label: string, orders: int, amount: int}> */
    public function byRegion(Period $period, int $limit = 10): array
    {
        $regions = [];
        $this->confirmedOrders($period)->select(['id', 'shipping_address', 'grand_total', 'refunded_total'])
            ->lazyById(500)->each(function (Order $o) use (&$regions) {
                $label = $o->shipping_address['region'] ?? 'Retiro en tienda';
                $regions[$label] ??= ['label' => $label, 'orders' => 0, 'amount' => 0];
                $regions[$label]['orders']++;
                $regions[$label]['amount'] += $o->grand_total - $o->refunded_total;
            });
        usort($regions, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return array_slice(array_values($regions), 0, $limit);
    }

    /**
     * Productos más o menos vendidos en el período, por unidades.
     * "Menos vendidos" considera los productos publicados, incluidos los que no vendieron nada.
     *
     * @return list<array{name: string, sku: ?string, units: int, amount: int}>
     */
    public function topProducts(Period $period, int $limit = 10, bool $least = false): array
    {
        $sales = OrderItem::query()->toBase()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.payment_status', self::CONFIRMED)
            ->where('orders.paid_at', '>=', $period->startUtc())->where('orders.paid_at', '<', $period->endUtc());

        if (! $least) {
            return $sales->groupBy('order_items.product_name')
                ->selectRaw('order_items.product_name as name, sum(order_items.quantity) as units, sum(order_items.line_total - order_items.discount_amount) as amount')
                ->orderByDesc('units')->orderBy('name')->limit($limit)->get()
                ->map(fn ($r) => ['name' => $r->name, 'sku' => null, 'units' => (int) $r->units, 'amount' => (int) $r->amount])
                ->all();
        }

        $byProduct = $sales->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id as product_id, sum(order_items.quantity) as units, sum(order_items.line_total - order_items.discount_amount) as amount');

        return DB::table('products')
            ->leftJoinSub($byProduct, 's', 's.product_id', '=', 'products.id')
            ->where('products.status', 'active')
            ->selectRaw('products.name as name, coalesce(s.units, 0) as units, coalesce(s.amount, 0) as amount')
            ->orderBy('units')->orderBy('products.name')->limit($limit)->get()
            ->map(fn ($r) => ['name' => $r->name, 'sku' => null, 'units' => (int) $r->units, 'amount' => (int) $r->amount])
            ->all();
    }

    /**
     * Evolución de clientes: cuentas creadas y compradores nuevos (primera compra confirmada) por tramo.
     *
     * @return array{accounts: array<string, int>, new_buyers: array<string, int>}
     */
    public function customerSeries(Period $period): array
    {
        $accounts = array_fill_keys($period->buckets(), 0);
        $buyers = $accounts;

        Customer::query()->where('created_at', '>=', $period->startUtc())->where('created_at', '<', $period->endUtc())
            ->select(['id', 'created_at'])->lazyById(500)
            ->each(function (Customer $c) use (&$accounts, $period) {
                $key = $period->bucketOf($c->created_at);
                if (array_key_exists($key, $accounts)) {
                    $accounts[$key]++;
                }
            });

        Order::query()->toBase()->whereIn('payment_status', self::CONFIRMED)
            ->groupBy('email')->selectRaw('email, min(paid_at) as first_paid')
            ->havingRaw('min(paid_at) >= ? and min(paid_at) < ?', [$period->startUtc()->toDateTimeString(), $period->endUtc()->toDateTimeString()])
            ->get()->each(function ($r) use (&$buyers, $period) {
                $key = $period->bucketOf(new \DateTimeImmutable($r->first_paid, new \DateTimeZone('UTC')));
                if (array_key_exists($key, $buyers)) {
                    $buyers[$key]++;
                }
            });

        return ['accounts' => $accounts, 'new_buyers' => $buyers];
    }

    /**
     * Embudo de compra con datos que la tienda sí registra (no hay medición de visitas):
     * carritos creados → carritos con correo o cliente → pedidos creados → pedidos pagados.
     * null si hay menos de FUNNEL_MIN_CARTS carritos en el período.
     *
     * @return list<array{label: string, count: int}>|null
     */
    public function funnel(Period $period): ?array
    {
        $carts = Cart::query()->where('created_at', '>=', $period->startUtc())->where('created_at', '<', $period->endUtc());
        $created = (clone $carts)->count();
        if ($created < self::FUNNEL_MIN_CARTS) {
            return null;
        }
        $orders = Order::query()->where('placed_at', '>=', $period->startUtc())->where('placed_at', '<', $period->endUtc());

        return [
            ['label' => 'Carritos creados', 'count' => $created],
            ['label' => 'Carritos con correo o cuenta', 'count' => (clone $carts)->where(fn ($q) => $q->whereNotNull('email')->orWhereNotNull('customer_id'))->count()],
            ['label' => 'Pedidos creados', 'count' => (clone $orders)->count()],
            ['label' => 'Pedidos pagados', 'count' => (clone $orders)->whereIn('payment_status', self::CONFIRMED)->count()],
        ];
    }
}
