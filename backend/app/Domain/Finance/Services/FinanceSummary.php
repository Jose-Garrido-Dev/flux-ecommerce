<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\OperatingCost;
use App\Domain\Finance\Support\Period;
use App\Domain\Shipping\Models\Shipment;

/**
 * Panel financiero (17.1): de las ventas confirmadas a la utilidad comercial estimada.
 *
 * Margen bruto = ventas netas (sin IVA) − costo de productos − costo de despachos.
 * Utilidad comercial estimada = margen bruto − comisiones de pago − embalaje − otros costos operativos.
 * Todo en pesos sin IVA salvo las ventas brutas, los reembolsos y los ingresos, que incluyen IVA.
 * Es una estimación de gestión, no un estado de resultados contable.
 */
class FinanceSummary
{
    public function __construct(
        private readonly SalesMetrics $metrics,
        private readonly FinanceSettings $settings,
    ) {}

    public function for(Period $period): array
    {
        $s = $this->metrics->summary($period);

        // Comisiones estimadas según lo configurado por medio de pago
        $commissions = 0;
        $byMethod = [];
        foreach ($this->metrics->byPaymentMethod($period) as $m) {
            $amount = $this->settings->commissionFor($m['code'], $m['amount'], $m['orders']);
            $commissions += $amount;
            $byMethod[] = [...$m, 'commission' => $amount];
        }

        $orderIds = $this->metrics->confirmedOrders($period)->select('id');
        $shipments = Shipment::query()->whereIn('order_id', $orderIds)->where('status', '!=', 'cancelled');
        $shippingCost = (int) (clone $shipments)->sum('cost_amount');
        $shipmentsWithoutCost = (clone $shipments)->whereNull('cost_amount')->count();

        $chargeable = $this->metrics->confirmedOrders($period)->where('payment_status', '!=', 'refunded')->count();
        $packaging = $this->settings->packagingPerOrder() * $chargeable;

        $operating = OperatingCost::query()
            ->where('incurred_on', '>=', $period->start->toDateString())
            ->where('incurred_on', '<', $period->end->toDateString())
            ->toBase()->groupBy('category')->selectRaw('category, sum(amount) as total')->pluck('total', 'category')
            ->map(fn ($v) => (int) $v)->all();
        $operatingTotal = array_sum($operating);

        $grossMargin = $s['net_revenue'] - $s['cogs'] - $shippingCost;
        $profit = $grossMargin - $commissions - $packaging - $operatingTotal;

        return [
            ...$s,
            'commissions' => $commissions,
            'commissions_by_method' => $byMethod,
            'commissions_configured' => $this->settings->isConfigured(),
            'shipping_cost' => $shippingCost,
            'shipments_without_cost' => $shipmentsWithoutCost,
            'packaging' => $packaging,
            'operating' => $operating,
            'operating_total' => $operatingTotal,
            'gross_margin' => $grossMargin,
            'gross_margin_percent' => $s['net_revenue'] > 0 ? round($grossMargin * 100 / $s['net_revenue'], 1) : null,
            'profit' => $profit,
            'profit_percent' => $s['net_revenue'] > 0 ? round($profit * 100 / $s['net_revenue'], 1) : null,
        ];
    }
}
