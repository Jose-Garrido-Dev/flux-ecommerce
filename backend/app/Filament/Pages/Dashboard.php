<?php

namespace App\Filament\Pages;

use App\Domain\Finance\Reports\ReportWriter;
use App\Domain\Finance\Services\FinanceSummary;
use App\Domain\Finance\Services\SalesMetrics;
use App\Domain\Finance\Support\Period;
use App\Domain\System\Services\AuditLogger;
use App\Filament\Concerns\HasHelpManual;
use App\Filament\Support\DashboardPreferences;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tablero de inicio (módulo 1): cifras reales calculadas desde los pedidos, con período, comparación,
 * alertas, actividad y personalización por usuario.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm, HasHelpManual;

    protected static ?string $title = 'Tablero';

    protected static ?string $navigationLabel = 'Tablero';

    protected static string|\UnitEnum|null $navigationGroup = 'Inicio';

    protected function helpManual(): string
    {
        return 'tablero';
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 3];
    }

    public function getWidgets(): array
    {
        $order = DashboardPreferences::widgets(auth()->user());

        return array_map(fn (string $key) => DashboardPreferences::WIDGETS[$key][0], $order);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label('Período')->options(Period::PRESETS)->selectablePlaceholder(false)
                ->default(fn () => DashboardPreferences::defaultPeriod(auth()->user()))->live(),
            DatePicker::make('from')->label('Desde')->maxDate(fn () => Period::now()->toDateString())
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            DatePicker::make('to')->label('Hasta')->maxDate(fn () => Period::now()->toDateString())
                ->afterOrEqual('from')->visible(fn (Get $get) => $get('period') === 'custom')
                ->helperText('Hasta dos años. Si el rango no es válido se usa el período guardado.'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->helpManualAction(),
            Action::make('customize')->label('Personalizar')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->modalHeading('Personalizar el tablero')
                ->modalDescription('Elige qué ver y en qué orden. Se guarda solo para tu usuario.')
                ->modalSubmitActionLabel('Guardar')
                ->fillForm(fn () => DashboardPreferences::formState(auth()->user()))
                ->schema([
                    Select::make('period')->label('Período con que abre el tablero')
                        ->options(array_diff_key(Period::PRESETS, ['custom' => true]))->required(),
                    CheckboxList::make('kpis')->label('Indicadores favoritos')->columns(2)
                        ->options(fn () => auth()->user()?->can('finance.view') ? DashboardPreferences::KPIS
                            : array_diff_key(DashboardPreferences::KPIS, ['margin' => true]))
                        ->helperText('Se muestran en «Indicadores del período».'),
                    Repeater::make('widgets')->label('Secciones (arrastra para ordenar)')
                        ->schema([
                            Hidden::make('key'),
                            Toggle::make('visible')->label(fn (Get $get) => DashboardPreferences::WIDGETS[$get('key')][1] ?? ''),
                        ])
                        ->addable(false)->deletable(false)->reorderable()->reorderableWithDragAndDrop()
                        ->reorderAction(fn ($action) => $action->label('Mover'))
                        ->moveUpAction(fn ($action) => $action->label('Subir'))
                        ->moveDownAction(fn ($action) => $action->label('Bajar')),
                ])
                ->action(function (array $data) {
                    DashboardPreferences::save(auth()->user(), array_values($data['widgets'] ?? []), $data['kpis'] ?? [], $data['period']);
                    Notification::make()->title('Tablero personalizado')->success()->send();
                    $this->redirect(static::getUrl());
                }),
            Action::make('export')->label('Exportar resumen')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn () => auth()->user()?->can('dashboard.export') ?? false)
                ->action(fn () => $this->exportSummary()),
            Action::make('reports')->label('Informes')->icon(Heroicon::OutlinedDocumentChartBar)
                ->visible(fn () => Reports::canAccess())
                ->url(fn () => Reports::getUrl()),
        ];
    }

    /** CSV con los indicadores del período elegido, sus definiciones y el período anterior. */
    public function exportSummary(): StreamedResponse
    {
        abort_unless(auth()->user()?->can('dashboard.export'), 403);
        $period = Period::fromFilters($this->filters, DashboardPreferences::defaultPeriod(auth()->user()));
        $metrics = app(SalesMetrics::class);
        $now = $metrics->summary($period);
        $before = $metrics->summary($period->previous());
        $cNow = $metrics->customers($period);
        $cBefore = $metrics->customers($period->previous());

        $rows = [
            ['Ingresos confirmados', $now['revenue'], $before['revenue'], 'Ventas pagadas menos reembolsos, con IVA y envío'],
            ['Ventas brutas', $now['gross'], $before['gross'], 'Total cobrado en pedidos pagados, antes de reembolsos'],
            ['Ingresos netos (sin IVA)', $now['net_revenue'], $before['net_revenue'], 'Ingresos confirmados menos IVA'],
            ['IVA', $now['net_tax'], $before['net_tax'], 'IVA incluido en los ingresos confirmados'],
            ['Descuentos', $now['discounts'], $before['discounts'], 'Cupones y promociones'],
            ['Reembolsos', $now['refunds'], $before['refunds'], 'Reembolsos completados de los pedidos del período'],
            ['Pedidos pagados', $now['orders'], $before['orders'], 'Pedidos con pago confirmado en el período'],
            ['Ticket promedio', $now['average_ticket'], $before['average_ticket'], 'Ventas brutas / pedidos pagados'],
            ['Clientes nuevos', $cNow['new'], $cBefore['new'], 'Primera compra pagada en el período'],
            ['Clientes recurrentes', $cNow['returning'], $cBefore['returning'], 'Ya habían comprado antes'],
        ];
        if (auth()->user()->can('finance.view')) {
            $finance = app(FinanceSummary::class);
            $rows[] = ['Margen comercial estimado', $finance->for($period)['gross_margin'], $finance->for($period->previous())['gross_margin'],
                'Ventas netas − costo de productos − costo de despachos'];
        }

        app(AuditLogger::class)->record('Dashboard.exported', null, [], ['period' => $period->toArray()]);
        $name = 'tablero_'.$period->toArray()['from'].'_'.$period->toArray()['to'].'.csv';

        return response()->streamDownload(function () use ($rows, $period) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Resumen del tablero', $period->label()], ';');
            fputcsv($out, ['Período anterior', $period->previous()->label()], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Indicador', 'Período', 'Período anterior', 'Variación %', 'Definición'], ';');
            foreach ($rows as [$label, $current, $previous, $definition]) {
                $change = SalesMetrics::change($current, $previous);
                fputcsv($out, [$label, $current, $previous, $change === null ? '' : ReportWriter::display($change, 'percent'), $definition], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
