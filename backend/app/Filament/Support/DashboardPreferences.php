<?php

namespace App\Filament\Support;

use App\Domain\Finance\Models\AdminPreference;
use App\Domain\Finance\Support\Period;
use App\Filament\Widgets\Dashboard;
use App\Filament\Widgets\InventoryAlerts;
use App\Models\User;

/**
 * Personalización del tablero (1.7) guardada por usuario en admin_preferences:
 * qué widgets ve y en qué orden, sus indicadores favoritos y el período con que abre.
 */
class DashboardPreferences
{
    /** clave → [clase, nombre visible] en el orden por defecto */
    public const WIDGETS = [
        'alerts' => [Dashboard\AlertsWidget::class, 'Alertas'],
        'sales_summary' => [Dashboard\SalesSummaryWidget::class, 'Ventas de hoy, la semana, el mes y el año'],
        'period_kpis' => [Dashboard\PeriodKpisWidget::class, 'Indicadores del período'],
        'operations' => [Dashboard\OperationsWidget::class, 'Pedidos, stock y carritos'],
        'sales_chart' => [Dashboard\SalesChart::class, 'Gráfico de ventas'],
        'category_chart' => [Dashboard\CategoryChart::class, 'Ventas por categoría'],
        'payment_chart' => [Dashboard\PaymentMethodsChart::class, 'Medios de pago'],
        'shipping_chart' => [Dashboard\ShippingMethodsChart::class, 'Métodos de envío'],
        'status_chart' => [Dashboard\OrderStatusChart::class, 'Pedidos por estado'],
        'region_chart' => [Dashboard\RegionChart::class, 'Regiones con más ventas'],
        'customers_chart' => [Dashboard\CustomersChart::class, 'Evolución de clientes'],
        'top_products' => [Dashboard\TopProductsWidget::class, 'Productos más y menos vendidos'],
        'funnel' => [Dashboard\FunnelWidget::class, 'Embudo de compra'],
        'activity' => [Dashboard\RecentActivityWidget::class, 'Actividad reciente'],
        'inventory_alerts' => [InventoryAlerts::class, 'Alertas de inventario'],
    ];

    /** Indicadores del período que se pueden marcar como favoritos (clave → nombre). */
    public const KPIS = [
        'revenue' => 'Ingresos confirmados', 'gross' => 'Ventas brutas', 'net_revenue' => 'Ingresos netos (sin IVA)',
        'orders' => 'Pedidos pagados', 'average_ticket' => 'Ticket promedio', 'refunds' => 'Reembolsos',
        'margin' => 'Margen comercial estimado', 'new_customers' => 'Clientes nuevos', 'returning_customers' => 'Clientes recurrentes',
        'discounts' => 'Descuentos otorgados',
    ];

    public const DEFAULT_KPIS = ['revenue', 'gross', 'net_revenue', 'orders', 'average_ticket', 'refunds', 'margin', 'new_customers', 'returning_customers'];

    public const DEFAULT_PERIOD = 'last_30';

    /** @return list<string> claves visibles, en orden */
    public static function widgets(?User $user): array
    {
        $saved = $user ? AdminPreference::get($user, 'dashboard.widgets') : null;
        if (! is_array($saved)) {
            return array_keys(self::WIDGETS);
        }

        return array_values(array_filter($saved, fn ($key) => isset(self::WIDGETS[$key])));
    }

    /** @return list<string> */
    public static function kpis(?User $user): array
    {
        $saved = $user ? AdminPreference::get($user, 'dashboard.kpis') : null;

        return is_array($saved) ? array_values(array_intersect(array_keys(self::KPIS), $saved)) : self::DEFAULT_KPIS;
    }

    public static function defaultPeriod(?User $user): string
    {
        $saved = $user ? AdminPreference::get($user, 'dashboard.period') : null;

        return is_string($saved) && isset(Period::PRESETS[$saved]) && $saved !== 'custom' ? $saved : self::DEFAULT_PERIOD;
    }

    /** @param list<array{key: string, visible: bool}> $widgets en el orden elegido */
    public static function save(User $user, array $widgets, array $kpis, string $period): void
    {
        $visible = array_values(array_map(fn ($w) => $w['key'], array_filter($widgets, fn ($w) => ($w['visible'] ?? false) && isset(self::WIDGETS[$w['key'] ?? '']))));
        AdminPreference::put($user, 'dashboard.widgets', $visible);
        AdminPreference::put($user, 'dashboard.kpis', array_values(array_intersect(array_keys(self::KPIS), $kpis)));
        AdminPreference::put($user, 'dashboard.period', isset(Period::PRESETS[$period]) && $period !== 'custom' ? $period : self::DEFAULT_PERIOD);
    }

    /** Estado del formulario "Personalizar": todos los widgets, primero los visibles en su orden. */
    public static function formState(User $user): array
    {
        $visible = self::widgets($user);
        $hidden = array_diff(array_keys(self::WIDGETS), $visible);
        $rows = [];
        foreach ([...$visible, ...$hidden] as $key) {
            $rows[] = ['key' => $key, 'name' => self::WIDGETS[$key][1], 'visible' => in_array($key, $visible, true)];
        }

        return ['widgets' => $rows, 'kpis' => self::kpis($user), 'period' => self::defaultPeriod($user)];
    }
}
