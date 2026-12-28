<?php

namespace App\Filament\Pages;

use App\Domain\Finance\Services\FinanceSummary;
use App\Domain\Finance\Support\Period;
use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\OperatingCosts\OperatingCostResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Finanzas → Panel financiero (17.1): de las ventas confirmadas a la utilidad comercial estimada. */
class FinancePanel extends Page implements HasForms
{
    use HasHelpManual, InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Panel financiero';

    protected static ?string $title = 'Panel financiero';

    protected static ?string $slug = 'finanzas';

    protected string $view = 'filament.pages.finance-panel';

    /** @var array<string, mixed> */
    public ?array $filters = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('finance.view') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(['period' => 'this_month']);
    }

    protected function helpManual(): string
    {
        return 'panel-financiero';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->helpManualAction(),
            Action::make('costs')->label('Costos operativos')->icon(Heroicon::OutlinedReceiptPercent)->color('gray')
                ->url(fn () => OperatingCostResource::getUrl('index'))->visible(fn () => OperatingCostResource::canViewAny()),
            Action::make('settings')->label('Comisiones y embalaje')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')
                ->url(fn () => FinanceSettingsPage::getUrl())->visible(fn () => FinanceSettingsPage::canAccess()),
            Action::make('reports')->label('Informes')->icon(Heroicon::OutlinedDocumentChartBar)
                ->url(fn () => Reports::getUrl())->visible(fn () => Reports::canAccess()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(3)->components([
            Select::make('period')->label('Período')->options(Period::PRESETS)->selectablePlaceholder(false)->live(),
            DatePicker::make('from')->label('Desde')->live()->visible(fn (Get $get) => $get('period') === 'custom'),
            DatePicker::make('to')->label('Hasta')->live()->visible(fn (Get $get) => $get('period') === 'custom'),
        ]);
    }

    public function period(): ?Period
    {
        $f = $this->filters ?? [];
        if (($f['period'] ?? 'this_month') === 'custom') {
            try {
                return Period::between($f['from'] ?? null, $f['to'] ?? null);
            } catch (ValidationException) {
                return null;
            }
        }

        return Period::fromFilters($f, 'this_month');
    }

    protected function getViewData(): array
    {
        $period = $this->period();

        return ['period' => $period, 'f' => $period ? app(FinanceSummary::class)->for($period) : null];
    }
}
