<?php

namespace App\Filament\Pages;

use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiReport;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Services\CommercialAdvisor;
use App\Domain\Ai\Services\CommercialAnalysis;
use App\Filament\Concerns\HasHelpManual;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Inteligencia → Análisis comercial (16.3): baja rotación, demanda, inventario, productos complementarios
 * y candidatos a promoción, calculados con los datos de la tienda. La IA solo agrega una lectura opcional.
 */
class CommercialAnalysisPage extends Page implements HasForms
{
    use HasHelpManual, InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 33;

    protected static ?string $navigationLabel = 'Análisis comercial';

    protected static ?string $title = 'Análisis comercial';

    protected static ?string $slug = 'ia/analisis-comercial';

    protected string $view = 'filament.ai.commercial';

    /** @var array<string, mixed> */
    public ?array $filters = ['days' => 30];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('reports.view') || $user?->can('ai.view'));
    }

    public function mount(): void
    {
        $this->form->fill(['days' => 30]);
    }

    protected function helpManual(): string
    {
        return 'analisis-comercial';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->helpManualAction(),
            Action::make('read')->label('Pedir lectura a la IA')->icon(Heroicon::OutlinedSparkles)
                ->visible(fn () => auth()->user()?->can('ai.create') && AiSetting::current()->featureEnabled('commercial'))
                ->requiresConfirmation()
                ->modalHeading('Pedir lectura a la IA')
                ->modalDescription('Se envían solo las cifras agregadas de esta página (nombres de productos y categorías, unidades y montos; ningún dato de clientes). Usa presupuesto de IA.')
                ->modalSubmitActionLabel('Pedir lectura')
                ->action(function (CommercialAnalysis $analysis, CommercialAdvisor $advisor) {
                    try {
                        $advisor->read($analysis->build((int) ($this->filters['days'] ?? 30)), auth()->user());
                        Notification::make()->success()->title('Lectura lista')->send();
                    } catch (AiUnavailable $e) {
                        Notification::make()->danger()->title('No se pudo pedir la lectura')->body($e->getMessage())->send();
                    }
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('filters')->columns(3)->components([
            Select::make('days')->label('Período')->options(CommercialAnalysis::DAYS)->selectablePlaceholder(false)->live(),
        ]);
    }

    protected function getViewData(): array
    {
        return [
            'a' => app(CommercialAnalysis::class)->build((int) ($this->filters['days'] ?? 30)),
            'report' => AiReport::query()->where('kind', 'commercial')->latest('id')->with('author')->first(),
            'disclaimer' => CommercialAdvisor::DISCLAIMER,
        ];
    }
}
