<?php

namespace App\Domain\Finance\Services;

use App\Domain\Orders\Models\Payment;
use App\Domain\System\Services\SettingsRepository;

/**
 * Costos que la tienda configura porque ninguna API los informa (17.2):
 * comisión de cada medio de pago (porcentaje + monto fijo por pedido, sin IVA) y costo de embalaje por pedido.
 * Sin configurar valen cero: el panel lo advierte en vez de inventar una comisión.
 */
class FinanceSettings
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /** @return array<string, array{rate_bp: int, fixed: int}> por código de medio de pago */
    public function commissions(): array
    {
        $saved = (array) $this->settings->get('finance', 'commissions', []);
        $out = [];
        foreach (array_keys(Payment::METHODS) as $code) {
            $out[$code] = [
                'rate_bp' => max(0, (int) ($saved[$code]['rate_bp'] ?? 0)),
                'fixed' => max(0, (int) ($saved[$code]['fixed'] ?? 0)),
            ];
        }

        return $out;
    }

    public function packagingPerOrder(): int
    {
        return max(0, (int) $this->settings->get('finance', 'packaging_per_order', 0));
    }

    /** true si la persona ya guardó esta configuración al menos una vez. */
    public function isConfigured(): bool
    {
        return $this->settings->get('finance', 'configured_at') !== null;
    }

    public function commissionFor(string $method, int $amount, int $orders = 1): int
    {
        $c = $this->commissions()[$method] ?? ['rate_bp' => 0, 'fixed' => 0];

        return intdiv($amount * $c['rate_bp'] + 5000, 10000) + $c['fixed'] * $orders;
    }
}
