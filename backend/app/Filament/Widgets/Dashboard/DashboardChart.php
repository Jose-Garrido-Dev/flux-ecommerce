<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Support\Period;
use Filament\Widgets\ChartWidget;

/** Base de los gráficos del tablero (1.3). */
abstract class DashboardChart extends ChartWidget
{
    use DashboardWidget;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    /** Paleta con contraste suficiente sobre fondo claro y oscuro. */
    public const PALETTE = ['#4f46e5', '#0891b2', '#d97706', '#16a34a', '#db2777', '#7c3aed', '#dc2626', '#0d9488', '#65a30d', '#64748b'];

    public function getDescription(): ?string
    {
        return $this->period()->label();
    }

    /** @param array<string, int> $series */
    protected static function labels(array $series): array
    {
        return array_map(fn ($k) => Period::bucketLabel($k), array_keys($series));
    }

    /** Números de los ejes y etiquetas con formato chileno (1.234.567). */
    protected function getOptions(): ?array
    {
        return ['locale' => 'es-CL', ...($this->chartOptions() ?? [])];
    }

    protected function chartOptions(): ?array
    {
        return null;
    }

    protected function moneyAxis(): array
    {
        return [
            'plugins' => ['legend' => ['display' => true]],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
