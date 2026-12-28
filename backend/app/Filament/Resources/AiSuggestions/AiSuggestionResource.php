<?php

namespace App\Filament\Resources\AiSuggestions;

use App\Domain\Ai\Models\AiSuggestion;
use App\Domain\Ai\Services\ContentAssistant;
use App\Domain\Ai\Services\SeoAudit;
use App\Domain\System\Services\AuditLogger;
use App\Filament\Resources\AiSuggestions\Pages\ManageAiSuggestions;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Products\ProductResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Inteligencia → Sugerencias de IA: textos propuestos que esperan revisión. Comparar antes/después,
 * ajustar si hace falta y aplicar o descartar. Nada llega a la tienda sin esta revisión.
 */
class AiSuggestionResource extends Resource
{
    protected static ?string $model = AiSuggestion::class;

    protected static ?string $slug = 'ia/sugerencias';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 31;

    protected static ?string $navigationLabel = 'Sugerencias de IA';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'sugerencia de IA';

    protected static ?string $pluralModelLabel = 'Sugerencias de IA';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = AiSuggestion::query()->where('status', 'pending')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sugerencias pendientes de revisión';
    }

    public static function targetUrl(AiSuggestion $s): ?string
    {
        if (! $s->target_id || ! $s->target()) {
            return null;
        }

        return match ($s->target_type) {
            'product' => ProductResource::getUrl('edit', ['record' => $s->target_id]),
            'category' => CategoryResource::getUrl('edit', ['record' => $s->target_id]),
            'blog_post' => BlogPostResource::getUrl('edit', ['record' => $s->target_id]),
            default => null,
        };
    }

    /** Avisos de largo para metatítulos y metadescripciones. */
    public static function lengthNote(string $field, ?string $value): ?string
    {
        $len = mb_strlen((string) $value);

        return match ($field) {
            'seo_title' => "{$len} caracteres (recomendado ".SeoAudit::TITLE_MIN.' a '.SeoAudit::TITLE_MAX.').',
            'seo_description' => "{$len} caracteres (recomendado ".SeoAudit::DESCRIPTION_MIN.' a '.SeoAudit::DESCRIPTION_MAX.').',
            default => "{$len} caracteres.",
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d-m-Y H:i')->sortable(),
                TextColumn::make('target_type')->label('Registro')
                    ->formatStateUsing(fn ($state) => AiSuggestion::TARGETS[$state]['label'] ?? $state)
                    ->description(fn (AiSuggestion $record) => $record->targetTitle())
                    ->url(fn (AiSuggestion $record) => self::targetUrl($record)),
                TextColumn::make('field')->label('Campo')->formatStateUsing(fn ($state) => AiSuggestion::FIELDS[$state] ?? $state),
                TextColumn::make('suggested_value')->label('Sugerencia')->limit(80)->wrap()
                    ->formatStateUsing(fn ($state) => strip_tags((string) $state)),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => AiSuggestion::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning', 'accepted' => 'success', default => 'gray'
                    }),
                TextColumn::make('requester.name')->label('Pedida por')->placeholder('—')->toggleable(),
                TextColumn::make('reviewer.name')->label('Revisada por')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(AiSuggestion::STATUSES)->default('pending'),
                SelectFilter::make('target_type')->label('Registro')->options(collect(AiSuggestion::TARGETS)->map(fn ($t) => $t['label'])->all()),
            ])
            ->recordActions([
                Action::make('review')->label('Revisar')->icon(Heroicon::OutlinedEye)
                    ->visible(fn (AiSuggestion $record) => $record->status === 'pending')
                    ->authorize(fn () => auth()->user()?->can('ai.update'))
                    ->modalHeading('Revisar sugerencia')
                    ->modalDescription(fn (AiSuggestion $record) => (AiSuggestion::TARGETS[$record->target_type]['label'] ?? '').': '.$record->targetTitle()
                        .' · '.(AiSuggestion::FIELDS[$record->field] ?? $record->field))
                    ->modalWidth('4xl')
                    ->fillForm(fn (AiSuggestion $record) => ['current' => strip_tags((string) $record->target()?->{$record->field}), 'suggested' => $record->suggested_value])
                    ->schema(fn (AiSuggestion $record) => [
                        Textarea::make('current')->label('Texto actual')->rows(5)->disabled()->dehydrated(false)->placeholder('(vacío)'),
                        Textarea::make('suggested')->label('Sugerencia (puedes ajustarla antes de aplicar)')->rows(8)->required()->maxLength(8000)
                            ->helperText(self::lengthNote($record->field, strip_tags($record->suggested_value))),
                        Text::make('Al aplicar, el texto se guarda en el registro y queda en la auditoría.'),
                    ])
                    ->modalSubmitActionLabel('Aplicar')
                    ->action(function (AiSuggestion $record, array $data, ContentAssistant $content) {
                        if (! $record->target()) {
                            Notification::make()->danger()->title('El registro ya no existe')->send();

                            return;
                        }
                        $record->forceFill(['suggested_value' => $data['suggested']])->save();
                        $content->accept($record, auth()->user());
                        Notification::make()->success()->title('Sugerencia aplicada')->send();
                    }),
                Action::make('discard')->label('Descartar')->icon(Heroicon::OutlinedXMark)->color('gray')
                    ->visible(fn (AiSuggestion $record) => $record->status === 'pending')
                    ->authorize(fn () => auth()->user()?->can('ai.update'))
                    ->requiresConfirmation()->modalHeading('Descartar sugerencia')->modalSubmitActionLabel('Descartar')
                    ->action(function (AiSuggestion $record) {
                        $record->markReviewed('rejected', auth()->id());
                        app(AuditLogger::class)->record('AiSuggestion.discarded', $record, [], ['field' => $record->field]);
                        Notification::make()->success()->title('Sugerencia descartada')->send();
                    }),
            ])
            ->emptyStateHeading('Sin sugerencias pendientes')
            ->emptyStateDescription('Las sugerencias se piden con los botones de IA en productos, categorías y artículos del blog.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiSuggestions::route('/')];
    }
}
