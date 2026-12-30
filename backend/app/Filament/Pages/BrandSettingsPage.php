<?php

namespace App\Filament\Pages;

use App\Domain\Content\Jobs\RevalidateStorefront;
use App\Domain\System\Services\AuditLogger;
use App\Domain\System\Services\BrandService;
use App\Domain\System\Services\SettingsRepository;
use App\Filament\Concerns\HasHelpManual;
use App\Filament\Forms\MediaUpload;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Configuración → Marca (Fase 15): logo, ícono y color del panel de cada cliente,
 * sin tocar el código. El nombre y la frase de la tienda están en Datos del negocio.
 */
class BrandSettingsPage extends Page implements HasForms
{
    use HasHelpManual, InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Marca';

    protected static ?string $title = 'Marca de la tienda';

    protected static ?string $slug = 'marca';

    protected string $view = 'filament.pages.business-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(BrandService $brand): void
    {
        $s = $brand->settings();
        $this->form->fill([
            'logo' => $s['logo'] ?? null,
            'logo_dark' => $s['logo_dark'] ?? null,
            'icon' => $s['icon'] ?? null,
            'panel_color' => $brand->panelColor(),
        ]);
    }

    protected function helpManual(): string
    {
        return 'marca';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Logo')
                    ->description('Aparece en la cabecera de la tienda, en el panel y en los correos. Sin logo se muestra el nombre de la tienda.')
                    ->columns(2)->schema([
                        MediaUpload::make('logo', 'Logo', 'marca')
                            ->helperText('PNG o WebP con fondo transparente, horizontal, de al menos 400 px de ancho.'),
                        MediaUpload::make('logo_dark', 'Logo para fondo oscuro (opcional)', 'marca')
                            ->helperText('Versión clara del logo para el modo oscuro. Si no se sube, se usa el logo normal.'),
                    ]),
                Section::make('Ícono')
                    ->description('Se ve en la pestaña del navegador y al guardar la tienda en el teléfono.')
                    ->schema([
                        MediaUpload::make('icon', 'Ícono', 'marca')
                            ->helperText('Imagen cuadrada de al menos 512 x 512 px. Suele ser el símbolo del logo, sin texto.'),
                    ]),
                Section::make('Panel de administración')
                    ->schema([
                        ColorPicker::make('panel_color')->label('Color principal del panel')->required()
                            ->regex('/^#[0-9a-fA-F]{6}$/')
                            ->helperText('Botones y enlaces del panel. Los colores de la tienda se eligen en Contenido → Temas.'),
                    ]),
            ]);
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $values = [];
        foreach (BrandService::FIELDS as $field) {
            $value = $state[$field] ?? null;
            $values[$field] = is_array($value) ? (array_values($value)[0] ?? null) : $value;
        }
        $values['panel_color'] = strtolower((string) $values['panel_color']);
        $settings->putMany('brand', $values);
        $audit->record('Setting.brand_updated', null, [], ['campos' => array_keys(array_filter($values))]);
        RevalidateStorefront::dispatch(['store']);

        Notification::make()->title('Marca guardada')->body('La tienda la muestra en unos segundos. Recarga el panel para ver el color nuevo.')->success()->send();
    }
}
