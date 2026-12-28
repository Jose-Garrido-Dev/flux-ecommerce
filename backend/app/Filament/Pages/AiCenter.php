<?php

namespace App\Filament\Pages;

use App\Domain\Ai\Models\AiConversation;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Models\AiSuggestion;
use App\Domain\Finance\Support\Period;
use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\AiConversations\AiConversationResource;
use App\Filament\Resources\AiRequests\AiRequestResource;
use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** Inteligencia → Centro de IA: estado de la conexión, gasto del mes contra el presupuesto, uso y pendientes. */
class AiCenter extends Page
{
    use HasHelpManual;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Centro de IA';

    protected static ?string $title = 'Centro de IA';

    protected static ?string $slug = 'ia';

    protected string $view = 'filament.ai.center';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ai.view') ?? false;
    }

    protected function helpManual(): string
    {
        return 'centro-ia';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->helpManualAction(),
            Action::make('settings')->label('Configuración de IA')->icon(Heroicon::OutlinedCog6Tooth)
                ->url(fn () => AiSettingsPage::getUrl())->visible(fn () => AiSettingsPage::canAccess()),
        ];
    }

    protected function getViewData(): array
    {
        $s = AiSetting::current();
        $start = Period::now()->startOfMonth()->utc();
        $spend = AiRequest::monthSpend();
        $month = AiRequest::query()->where('created_at', '>=', $start);

        return [
            'settings' => $s,
            'spend' => $spend,
            'budget' => (int) $s->monthly_budget,
            'percent' => $s->monthly_budget > 0 ? min(100, (int) round($spend * 100 / $s->monthly_budget)) : 0,
            'byFeature' => (clone $month)->groupBy('feature')
                ->select('feature', DB::raw('count(*) as total'), DB::raw('sum(input_tokens) as input_tokens'), DB::raw('sum(output_tokens) as output_tokens'), DB::raw('sum(cost_estimate) as cost'))
                ->get(),
            'errors' => (clone $month)->whereIn('status', ['error', 'invalid_output', 'blocked'])->count(),
            'recent' => AiRequest::query()->latest('id')->limit(8)->get(),
            'pendingSuggestions' => AiSuggestion::query()->where('status', 'pending')->count(),
            'handoffs' => AiConversation::query()->whereNotNull('handoff_requested_at')->where('handoff_requested_at', '>=', now()->subDays(7))->count(),
            'conversations' => AiConversation::query()->where('created_at', '>=', $start)->count(),
            'links' => [
                'history' => AiRequestResource::getUrl('index'),
                'suggestions' => AiSuggestionResource::getUrl('index'),
                'conversations' => AiConversationResource::getUrl('index'),
            ],
        ];
    }
}
