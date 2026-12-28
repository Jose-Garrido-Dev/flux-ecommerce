<?php

namespace App\Filament\Pages;

use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Services\ConnectionTester;
use App\Domain\Content\Jobs\RevalidateStorefront;
use App\Filament\Concerns\HasHelpManual;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Inteligencia → Configuración de IA: proveedor, modelo, clave cifrada, funciones, límites, presupuesto,
 * asistente y retención. Todo parte apagado; la conexión queda "No verificada" hasta probarla.
 */
class AiSettingsPage extends Page implements HasForms
{
    use HasHelpManual, InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 36;

    protected static ?string $navigationLabel = 'Configuración de IA';

    protected static ?string $title = 'Configuración de IA';

    protected static ?string $slug = 'ia/configuracion';

    protected string $view = 'filament.pages.business-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ai.configure') ?? false;
    }

    public function mount(): void
    {
        $s = AiSetting::current();
        $limits = [...AiSetting::DEFAULT_LIMITS, ...($s->limits ?? [])];
        $k = $s->knowledge ?? [];
        $this->form->fill([
            'enabled' => $s->enabled,
            'provider' => $s->provider,
            'model' => $s->model,
            'base_url' => $s->base_url,
            'api_key' => null,
            'effort' => $s->effort,
            'features' => $s->features ?? [],
            'monthly_budget' => $s->monthly_budget ?: null,
            'price_input_usd' => $s->price_input_usd,
            'price_output_usd' => $s->price_output_usd,
            'usd_rate' => $s->usd_rate,
            'assistant_name' => $s->assistant_name,
            'welcome_message' => $s->welcome_message,
            'language' => $s->language ?: 'es-CL',
            'instructions' => $s->instructions,
            'tools' => $s->tools ?? array_keys(AiSetting::TOOLS),
            'size_guide' => $k['size_guide'] ?? null,
            'shipping_policy' => $k['shipping_policy'] ?? null,
            'returns_policy' => $k['returns_policy'] ?? null,
            'faq' => $k['faq'] ?? null,
            ...collect($limits)->mapWithKeys(fn ($v, $key) => ["limit_{$key}" => $v])->all(),
            'retention_days' => $s->retention_days ?: 90,
        ]);
    }

    protected function helpManual(): string
    {
        return 'configuracion-ia';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->helpManualAction(),
            Action::make('center')->label('Centro de IA')->icon(Heroicon::OutlinedSparkles)->color('gray')->url(fn () => AiCenter::getUrl()),
            Action::make('test')->label('Probar conexión')->icon(Heroicon::OutlinedSignal)
                ->requiresConfirmation()
                ->modalHeading('Probar la conexión con el proveedor')
                ->modalDescription('Se envía una pregunta mínima con la configuración guardada (no con lo que no hayas guardado). Usa unos pocos tokens del presupuesto.')
                ->modalSubmitActionLabel('Probar')
                ->action(function (ConnectionTester $tester) {
                    $result = $tester->run(auth()->user());
                    Notification::make()->title($result['ok'] ? 'Conexión verificada' : 'La conexión falló')
                        ->body($result['message'])->{$result['ok'] ? 'success' : 'danger'}()->persistent()->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $s = AiSetting::current();

        return $schema->statePath('data')->components([
            Section::make('Estado')->schema([
                Text::make(fn () => match (true) {
                    ! $s->exists => 'Aún no hay configuración guardada. La IA está apagada.',
                    $s->isVerified() => 'Conexión verificada el '.$s->verified_at->timezone(config('flux.display_timezone'))->format('d-m-Y H:i').'.',
                    default => 'No verificada: guarda la configuración y usa "Probar conexión". '.($s->last_check_message ? 'Última prueba: '.$s->last_check_message : ''),
                }),
                Toggle::make('enabled')->label('IA activada')->live()
                    ->helperText('Apagada no se hace ninguna llamada al proveedor, aunque haya funciones marcadas.'),
            ]),
            Section::make('Proveedor y modelo')->columns(2)->schema([
                Select::make('provider')->label('Proveedor')->options(AiSetting::PROVIDERS)->live()
                    ->required(fn (Get $get) => (bool) $get('enabled')),
                TextInput::make('model')->label('Modelo')->maxLength(120)
                    ->required(fn (Get $get) => (bool) $get('enabled'))
                    ->regex('/^[A-Za-z0-9._:\/-]+$/')
                    ->helperText(fn (Get $get) => $get('provider') === 'openai_compatible'
                        ? 'El nombre exacto del modelo en ese servicio, por ejemplo "llama3.1" en Ollama.'
                        : 'Identificador del modelo de Claude, por ejemplo claude-opus-5-6 (más capaz) o claude-haiku-5-5 (más económico).'),
                TextInput::make('base_url')->label('Dirección del servicio')->url()->maxLength(255)
                    ->required(fn (Get $get) => $get('provider') === 'openai_compatible')
                    ->helperText(fn (Get $get) => $get('provider') === 'openai_compatible'
                        ? 'Ejemplos: https://api.openai.com/v1 o, con Ollama en el mismo servidor, http://ollama:11434/v1.'
                        : 'Déjala vacía para usar la dirección oficial de Anthropic.'),
                TextInput::make('api_key')->label('Clave de API')->password()->revealable(false)->maxLength(500)
                    ->placeholder($s->api_key ? '•••••••• (guardada; vacío = no cambiar)' : null)
                    ->helperText('Se guarda cifrada. Nunca se muestra de nuevo ni queda en la auditoría. Ollama no necesita clave.'),
                Select::make('effort')->label('Nivel de esfuerzo')->options(AiSetting::EFFORTS)->placeholder('Predeterminado del modelo')
                    ->visible(fn (Get $get) => $get('provider') !== 'openai_compatible')
                    ->helperText('Solo en modelos de Claude que lo admiten. Más esfuerzo = respuestas más cuidadas y más tokens.'),
            ]),
            Section::make('Costos y presupuesto')->columns(2)
                ->description('Los precios cambian: cópialos de la página de precios de tu proveedor. Con Ollama en tu servidor puedes poner 0.')
                ->schema([
                    TextInput::make('price_input_usd')->label('Precio por millón de tokens de entrada (USD)')->numeric()->minValue(0)->maxValue(1000)
                        ->required(fn (Get $get) => (bool) $get('enabled')),
                    TextInput::make('price_output_usd')->label('Precio por millón de tokens de salida (USD)')->numeric()->minValue(0)->maxValue(1000)
                        ->required(fn (Get $get) => (bool) $get('enabled')),
                    TextInput::make('usd_rate')->label('Valor del dólar (CLP)')->integer()->minValue(1)->maxValue(10000)
                        ->required(fn (Get $get) => (bool) $get('enabled')),
                    TextInput::make('monthly_budget')->label('Presupuesto mensual (CLP)')->integer()->minValue(1)->maxValue(100000000)
                        ->required(fn (Get $get) => (bool) $get('enabled'))
                        ->helperText('Al alcanzarlo, la IA se detiene hasta el mes siguiente (calendario de Chile).'),
                ]),
            Section::make('Funciones')->schema([
                CheckboxList::make('features')->label('Funciones activas')->options(AiSetting::FEATURES)->columns(2),
            ]),
            Section::make('Asistente de compradores')->columns(2)->collapsible()->schema([
                TextInput::make('assistant_name')->label('Nombre del asistente')->maxLength(60)->placeholder('Asistente'),
                Select::make('language')->label('Idioma')->options(AiSetting::LANGUAGES)->required(),
                TextInput::make('welcome_message')->label('Mensaje de bienvenida')->maxLength(300)->columnSpanFull(),
                Textarea::make('instructions')->label('Indicaciones de la tienda')->rows(4)->maxLength(3000)->columnSpanFull()
                    ->helperText('Tono, temas a destacar o evitar. No pueden saltarse las reglas fijas: el asistente nunca crea ni cambia pedidos, pagos, precios ni stock.'),
                CheckboxList::make('tools')->label('Datos a los que puede acceder (todo es solo lectura)')->options(AiSetting::TOOLS)->columns(2)->columnSpanFull(),
            ]),
            Section::make('Fuentes de conocimiento')->collapsible()->collapsed()
                ->description('Textos que el asistente usa para responder. Vacío = dice que la tienda no publicó esa información.')
                ->schema([
                    Textarea::make('size_guide')->label('Guía de tallas y medidas')->rows(4)->maxLength(4000),
                    Textarea::make('shipping_policy')->label('Política de envíos')->rows(4)->maxLength(4000),
                    Textarea::make('returns_policy')->label('Política de cambios y devoluciones')->rows(4)->maxLength(4000),
                    Textarea::make('faq')->label('Preguntas frecuentes')->rows(6)->maxLength(6000),
                ]),
            Section::make('Límites')->columns(3)->collapsible()->collapsed()->schema([
                TextInput::make('limit_assistant_per_minute')->label('Mensajes por minuto por visitante')->integer()->minValue(1)->maxValue(60)->required(),
                TextInput::make('limit_assistant_per_day')->label('Mensajes por día por conversación')->integer()->minValue(1)->maxValue(1000)->required(),
                TextInput::make('limit_assistant_daily_conversations')->label('Conversaciones nuevas por día por visitante')->integer()->minValue(1)->maxValue(500)->required(),
                TextInput::make('limit_admin_per_minute')->label('Solicitudes por minuto por usuario del panel')->integer()->minValue(1)->maxValue(120)->required(),
                TextInput::make('limit_max_output_tokens')->label('Máximo de tokens por respuesta')->integer()->minValue(500)->maxValue(32000)->required(),
                TextInput::make('limit_max_message_chars')->label('Largo máximo del mensaje del comprador')->integer()->minValue(100)->maxValue(2000)->required(),
            ]),
            Section::make('Historial y privacidad')->collapsible()->collapsed()->schema([
                TextInput::make('retention_days')->label('Días que se guardan las conversaciones del asistente')->integer()->minValue(1)->maxValue(730)->required()
                    ->helperText('Se borran solas cada noche. El historial de uso (sin textos ni datos personales) se guarda 13 meses para el control de gasto.'),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $s = AiSetting::current();

        $values = [
            'enabled' => (bool) $state['enabled'],
            'provider' => $state['provider'] ?: null,
            'model' => filled($state['model']) ? trim($state['model']) : null,
            'base_url' => filled($state['base_url']) ? rtrim(trim($state['base_url']), '/') : null,
            'effort' => $state['provider'] === 'openai_compatible' ? null : ($state['effort'] ?: null),
            'features' => array_values($state['features'] ?? []),
            'tools' => array_values($state['tools'] ?? []),
            'monthly_budget' => (int) ($state['monthly_budget'] ?? 0),
            'price_input_usd' => $state['price_input_usd'] !== null && $state['price_input_usd'] !== '' ? (float) $state['price_input_usd'] : null,
            'price_output_usd' => $state['price_output_usd'] !== null && $state['price_output_usd'] !== '' ? (float) $state['price_output_usd'] : null,
            'usd_rate' => $state['usd_rate'] ? (int) $state['usd_rate'] : null,
            'assistant_name' => $state['assistant_name'] ?: null,
            'welcome_message' => $state['welcome_message'] ?: null,
            'language' => $state['language'],
            'instructions' => $state['instructions'] ?: null,
            'knowledge' => array_filter([
                'size_guide' => $state['size_guide'] ?? null, 'shipping_policy' => $state['shipping_policy'] ?? null,
                'returns_policy' => $state['returns_policy'] ?? null, 'faq' => $state['faq'] ?? null,
            ], fn ($v) => filled($v)),
            'limits' => collect(AiSetting::DEFAULT_LIMITS)->mapWithKeys(fn ($d, $key) => [$key => (int) ($state["limit_{$key}"] ?? $d)])->all(),
            'retention_days' => (int) $state['retention_days'],
            'updated_by' => auth()->id(),
        ];
        if (filled($state['api_key'] ?? null)) {
            $values['api_key'] = trim($state['api_key']);
        }

        $s->fill($values);
        if ($s->enabled && $s->provider === 'anthropic' && ! filled($s->api_key)) {
            throw ValidationException::withMessages(['data.api_key' => 'Claude necesita una clave de API.']);
        }
        if ($s->enabled && ! $s->isConfigured()) {
            throw ValidationException::withMessages(['data.enabled' => 'Para activar la IA completa proveedor, modelo, clave, precios, valor del dólar y presupuesto.']);
        }
        $s->save();
        // La tienda muestra u oculta la burbuja del asistente según esta configuración
        RevalidateStorefront::dispatch(['store']);

        $this->data['api_key'] = null;
        Notification::make()->title('Configuración de IA guardada')
            ->body($s->isVerified() ? null : 'La conexión está "No verificada". Usa "Probar conexión".')
            ->success()->send();
    }
}
