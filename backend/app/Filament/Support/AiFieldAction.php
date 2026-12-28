<?php

namespace App\Filament\Support;

use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Models\AiSuggestion;
use App\Domain\Ai\Services\ContentAssistant;
use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Botón "Sugerir con IA" junto a un campo. Abre una comparación antes/después; solo "Aplicar" copia el texto
 * al campo, y el registro se guarda recién cuando la persona presiona Guardar.
 */
class AiFieldAction
{
    /** Campos del formulario que se envían como contexto (sin datos de clientes). */
    private const CONTEXT = ['name', 'brand_id', 'primary_category_id', 'tags', 'short_description', 'description', 'title', 'excerpt', 'body', 'seo_title', 'seo_description'];

    public static function make(string $target, string $field, string $label = 'Sugerir con IA'): Action
    {
        $feature = ContentAssistant::featureFor($target, $field);

        return Action::make('ai_'.$field)
            ->label($label)
            ->icon(Heroicon::OutlinedSparkles)
            ->visible(fn () => auth()->user()?->can('ai.create') && AiSetting::current()->featureEnabled($feature))
            ->modalHeading('Sugerencia de la IA')
            ->modalDescription('Compara y ajusta. "Aplicar" copia el texto al campo; el cambio se guarda cuando presionas Guardar.')
            ->modalWidth('4xl')
            ->mountUsing(function (Action $action, ?Schema $schema, Get $get, ?Model $record, ContentAssistant $content) use ($target, $field) {
                $state = [];
                foreach (self::CONTEXT as $key) {
                    $state[$key] = $get($key);
                }
                try {
                    $suggestion = $content->suggest($target, $field, $state, $record, auth()->user());
                } catch (AiUnavailable $e) {
                    Notification::make()->danger()->title('La IA no pudo sugerir un texto')->body($e->getMessage())->send();
                    $action->cancel();

                    return;
                }
                $schema?->fill([
                    'suggestion_id' => $suggestion->id,
                    'current' => strip_tags((string) $get($field)),
                    'suggested' => $suggestion->suggested_value,
                ]);
            })
            ->schema([
                Hidden::make('suggestion_id'),
                Textarea::make('current')->label('Texto actual')->rows(4)->disabled()->dehydrated(false)->placeholder('(vacío)'),
                Textarea::make('suggested')->label('Sugerencia (puedes ajustarla)')->rows(8)->required()->maxLength(8000)
                    ->helperText(fn (Get $get) => AiSuggestionResource::lengthNote($field, strip_tags((string) $get('suggested')))),
                Text::make('Revisa que los datos sean correctos: la IA solo conoce lo que está en este formulario. Si no la aplicas, queda pendiente en Sugerencias de IA.'),
            ])
            ->modalSubmitActionLabel('Aplicar')
            ->action(function (array $data, Set $set) use ($field) {
                $set($field, $data['suggested']);
                $suggestion = AiSuggestion::query()->find($data['suggestion_id'] ?? null);
                if ($suggestion && $suggestion->status === 'pending' && $suggestion->requested_by === auth()->id()) {
                    $suggestion->forceFill(['suggested_value' => $data['suggested']])->save();
                    $suggestion->markReviewed('accepted', auth()->id());
                }
                Notification::make()->success()->title('Texto aplicado al campo')->body('Recuerda guardar los cambios.')->send();
            });
    }
}
