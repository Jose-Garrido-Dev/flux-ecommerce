<?php

namespace App\Filament\Pages;

use App\Domain\Finance\Services\FinanceSettings;
use App\Domain\Orders\Models\Payment;
use App\Domain\System\Services\SettingsRepository;
use App\Filament\Concerns\HasHelpManual;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Finanzas → Comisiones y embalaje (17.2). Ninguna pasarela informa su comisión por API,
 * por eso la tienda la ingresa según su contrato. Sin configurar valen cero.
 */
class FinanceSettingsPage extends Page implements HasForms
{
    use HasHelpManual, InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 12;

    protected static ?string $navigationLabel = 'Comisiones y embalaje';

    protected static ?string $title = 'Comisiones y costo de embalaje';

    protected static ?string $slug = 'finanzas/comisiones';

    protected string $view = 'filament.pages.business-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('finance.update') ?? false;
    }

    public function mount(FinanceSettings $finance): void
    {
        $state = ['packaging_per_order' => $finance->packagingPerOrder()];
        foreach ($finance->commissions() as $code => $c) {
            $state["{$code}_percent"] = $c['rate_bp'] / 100;
            $state["{$code}_fixed"] = $c['fixed'];
        }
        $this->form->fill($state);
    }

    protected function helpManual(): string
    {
        return 'comisiones-embalaje';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (Payment::METHODS as $code => $label) {
            $sections[] = Section::make($label)->columns(2)->schema([
                TextInput::make("{$code}_percent")->label('Comisión (%)')->numeric()->minValue(0)->maxValue(20)->step(0.01)->suffix('%')
                    ->required()->helperText('Sin IVA, según tu contrato. Ejemplo: 2,95.'),
                TextInput::make("{$code}_fixed")->label('Monto fijo por pedido')->integer()->minValue(0)->maxValue(100000)->prefix('$')
                    ->required()->helperText('Sin IVA. Cero si no hay cargo fijo.'),
            ]);
        }

        return $schema->statePath('data')->components([
            ...$sections,
            Section::make('Embalaje')->schema([
                TextInput::make('packaging_per_order')->label('Costo de embalaje por pedido')->integer()->minValue(0)->maxValue(1000000)->prefix('$')
                    ->required()->helperText('Promedio sin IVA de caja, relleno y cinta por pedido. Si prefieres registrar compras de embalaje como costo operativo, deja cero.'),
            ]),
        ]);
    }

    public function save(SettingsRepository $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $commissions = [];
        foreach (array_keys(Payment::METHODS) as $code) {
            $commissions[$code] = [
                'rate_bp' => (int) round(((float) str_replace(',', '.', (string) $state["{$code}_percent"])) * 100),
                'fixed' => (int) $state["{$code}_fixed"],
            ];
        }
        $settings->putMany('finance', [
            'commissions' => $commissions,
            'packaging_per_order' => (int) $state['packaging_per_order'],
            'configured_at' => now()->toIso8601String(),
        ]);
        Notification::make()->title('Comisiones y embalaje guardados')->success()->send();
    }
}
