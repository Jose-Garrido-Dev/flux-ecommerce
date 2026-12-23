<?php

namespace App\Filament\Support;

use App\Domain\Customers\Models\Customer;
use App\Domain\Finance\Support\Period;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\InventoryReport;
use App\Domain\Notifications\Models\EmailLog;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Payment;
use App\Domain\Payments\Models\PaymentGateway;
use App\Domain\Payments\Models\Refund;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Shipping\Models\Courier;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\Models\ShippingIncident;
use App\Domain\System\Models\AuditLog;
use App\Domain\System\Models\SystemHeartbeat;
use App\Filament\Pages\PaymentSettingsPage;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\Couriers\CourierResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\EmailLogs\EmailLogResource;
use App\Filament\Resources\InventoryLevels\InventoryLevelResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Returns\ReturnResource;
use App\Filament\Resources\ShippingIncidents\ShippingIncidentResource;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\User;
use App\Support\Labels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alertas accionables (1.5) y actividad reciente (1.6) del tablero.
 * Cada alerta aparece solo si hay algo que atender y solo para quien tiene permiso sobre ese módulo.
 */
class DashboardFeed
{
    /** @return list<array{label: string, detail: string, count: int, color: string, url: ?string}> */
    public function alerts(User $user): array
    {
        $alerts = [];
        $add = function (bool $allowed, int $count, string $label, string $detail, string $color, ?string $url) use (&$alerts) {
            if ($allowed && $count > 0) {
                $alerts[] = compact('label', 'detail', 'count', 'color', 'url');
            }
        };

        if ($user->can('orders.view')) {
            $add(true, Order::query()->where('status', 'processing')->where('fulfillment_status', 'unfulfilled')
                ->where('paid_at', '<=', now()->subDay())->count(),
                'Pedidos pagados sin preparar', 'Pagados hace más de 24 horas y todavía sin despacho.', 'danger',
                OrderResource::getUrl('index', ['filters' => ['status' => ['value' => 'processing'], 'fulfillment_status' => ['value' => 'unfulfilled']]]));
            $add(true, Payment::query()->where('method_code', 'bank_transfer')->where('status', 'pending')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
                'Transferencias por conciliar', 'Revisa la cartola y confirma o anula cada transferencia.', 'warning',
                OrderResource::getUrl('index', ['filters' => ['payment_status' => ['value' => 'pending']]]));
        }
        if ($user->can('returns.view')) {
            $add(true, ReturnRequest::query()->where('type', 'return')->where('status', 'received')->count(),
                'Devoluciones por reembolsar', 'El producto ya llegó: falta resolver y registrar el reembolso.', 'warning',
                ReturnResource::getUrl('index', ['filters' => ['status' => ['value' => 'received']]]));
        }
        if ($user->can('orders.view')) {
            $add(true, Refund::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->count(),
                'Reembolsos fallidos', 'La pasarela rechazó el reembolso en los últimos 30 días: el cliente aún no recibe su dinero.', 'danger',
                OrderResource::getUrl('index', ['filters' => ['payment_status' => ['value' => 'paid']]]));
        }
        if ($user->can('inventory.view')) {
            $out = DB::query()->fromSub(app(InventoryReport::class)->outOfStock(), 'x')->count();
            $add(true, $out, 'Productos sin stock', 'No se pueden comprar en la tienda.', 'danger',
                InventoryLevelResource::getUrl('index', ['filters' => ['state' => ['value' => 'out']]]));
        }
        if ($user->can('settings.view')) {
            $add(true, EmailLog::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count(),
                'Correos fallidos', 'En los últimos 7 días. Revisa la configuración de correo y reenvíalos.', 'danger',
                EmailLogResource::getUrl('index', ['filters' => ['status' => ['value' => 'failed']]]));
        }
        if ($user->can('shipping.view')) {
            $add(true, ShippingIncident::query()->whereIn('status', ['open', 'in_progress'])->count(),
                'Incidencias de despacho abiertas', 'Atrasos, direcciones incorrectas, paquetes dañados u otras.', 'warning',
                ShippingIncidentResource::getUrl('index'));
            $add(true, Courier::query()->where('enabled', true)->whereNotNull('last_error')->count(),
                'Errores en couriers', 'La última conexión con el courier falló.', 'danger', CourierResource::getUrl('index'));
        }
        if ($user->can('settings.manage')) {
            $gateways = PaymentGateway::query()->get();
            $add(true, $gateways->filter(fn (PaymentGateway $g) => $g->enabled && (! $g->isVerified() || filled($g->last_error)))->count(),
                'Problemas en pasarelas de pago', 'Una pasarela activa no está verificada o su última operación falló.', 'danger',
                PaymentSettingsPage::getUrl());
            $add(true, $gateways->filter(fn (PaymentGateway $g) => ! $g->enabled && filled($g->credentials))->count()
                + Courier::query()->where('enabled', false)->whereNotNull('credentials')->count(),
                'Integraciones desactivadas', 'Tienen credenciales guardadas pero están apagadas.', 'gray', PaymentSettingsPage::getUrl());
        }
        if ($user->can('system.view')) {
            $stale = collect(['scheduler' => 'programador de tareas', 'worker' => 'procesador de colas'])
                ->filter(function ($label, $name) {
                    $seen = SystemHeartbeat::query()->where('name', $name)->value('last_seen_at');

                    return ! $seen || now()->diffInMinutes($seen, true) > 3;
                });
            $add(true, $stale->count(), 'Tareas programadas detenidas',
                'Sin señal de: '.$stale->implode(', ').'. Correos, reservas y despachos dependen de ellos.', 'danger', null);
            if (Schema::hasTable('failed_jobs')) {
                $add(true, DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(7))->count(),
                    'Tareas en segundo plano fallidas', 'En los últimos 7 días. Revisa el registro del servidor.', 'danger', null);
            }
        }

        return $alerts;
    }

    /**
     * Últimos eventos relevantes, mezclados y ordenados por fecha.
     *
     * @return list<array{at: \DateTimeInterface, type: string, text: string, url: ?string}>
     */
    public function recentActivity(User $user, int $limit = 15): array
    {
        $items = collect();
        $tz = Period::timezone();

        if ($user->can('orders.view')) {
            Order::query()->whereNotNull('paid_at')->latest('paid_at')->limit(6)->get(['id', 'number', 'grand_total', 'paid_at'])
                ->each(fn (Order $o) => $items->push(['at' => $o->paid_at, 'type' => 'Compra',
                    'text' => "Pedido {$o->number} pagado por $".number_format($o->grand_total, 0, ',', '.'), 'url' => OrderResource::getUrl('view', ['record' => $o])]));
            Shipment::query()->with('order:id,number')->whereNotNull('shipped_at')->latest('shipped_at')->limit(5)->get()
                ->each(fn (Shipment $s) => $items->push(['at' => $s->shipped_at, 'type' => 'Despacho',
                    'text' => "Pedido {$s->order?->number} despachado con {$s->carrier_name}", 'url' => $s->order ? OrderResource::getUrl('view', ['record' => $s->order]) : null]));
            Refund::query()->with('order:id,number')->where('status', 'completed')->latest('id')->limit(5)->get()
                ->each(fn (Refund $r) => $items->push(['at' => $r->created_at, 'type' => 'Reembolso',
                    'text' => 'Reembolso de $'.number_format($r->amount, 0, ',', '.')." en el pedido {$r->order?->number}", 'url' => $r->order ? OrderResource::getUrl('view', ['record' => $r->order]) : null]));
        }
        if ($user->can('customers.view')) {
            Customer::query()->latest('id')->limit(5)->get(['id', 'first_name', 'last_name', 'created_at'])
                ->each(fn (Customer $c) => $items->push(['at' => $c->created_at, 'type' => 'Cliente nuevo',
                    'text' => trim($c->first_name.' '.$c->last_name).' creó su cuenta', 'url' => CustomerResource::getUrl('view', ['record' => $c])]));
        }
        if ($user->can('inventory.view')) {
            StockMovement::query()->with('variant:id,sku')->whereNotIn('type', ['reservation', 'reservation_release', 'sale_out'])
                ->latest('id')->limit(5)->get()
                ->each(fn (StockMovement $m) => $items->push(['at' => $m->created_at, 'type' => 'Inventario',
                    'text' => $m->type->label().' de '.abs($m->quantity).' u. en '.($m->variant?->sku ?? 'variante eliminada'), 'url' => StockMovementResource::getUrl('index')]));
        }
        if ($user->can('audit.view')) {
            $names = [];
            AuditLog::query()->where('actor_type', 'user')
                ->where(fn ($q) => $q->where('action', 'like', 'Product.%')->orWhere('action', 'Page.published')
                    ->orWhere('action', 'like', 'Setting.%')->orWhere('action', 'like', 'PaymentGateway.%')->orWhere('action', 'like', 'Role.%')
                    ->orWhere('action', 'like', 'Coupon.%')->orWhere('action', 'like', 'OperatingCost.%'))
                ->latest('id')->limit(6)->get()
                ->each(function (AuditLog $a) use ($items, &$names) {
                    $names[$a->actor_id] ??= User::query()->whereKey($a->actor_id)->value('name');
                    $items->push(['at' => $a->created_at, 'type' => 'Cambio en el panel',
                        'text' => Labels::action($a->action).($names[$a->actor_id] ? ' · '.$names[$a->actor_id] : ''), 'url' => AuditLogResource::getUrl('index')]);
                });
        }

        return $items->filter(fn ($i) => $i['at'] !== null)
            ->sortByDesc(fn ($i) => $i['at']->getTimestamp())
            ->take($limit)
            ->map(fn ($i) => [...$i, 'at' => $i['at']->copy()->setTimezone($tz)])
            ->values()->all();
    }
}
