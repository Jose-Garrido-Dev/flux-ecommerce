<?php

namespace App\Filament\Resources\AiConversations;

use App\Domain\Ai\Models\AiConversation;
use App\Domain\Ai\Models\AiSetting;
use App\Filament\Resources\AiConversations\Pages\ManageAiConversations;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Inteligencia → Conversaciones del asistente: para revisar la calidad de las respuestas y las derivaciones. */
class AiConversationResource extends Resource
{
    protected static ?string $model = AiConversation::class;

    protected static ?string $slug = 'ia/conversaciones';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 32;

    protected static ?string $navigationLabel = 'Conversaciones del asistente';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'conversación';

    protected static ?string $pluralModelLabel = 'Conversaciones del asistente';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->defaultSort('last_activity_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Inicio')->dateTime('d-m-Y H:i')->sortable(),
                TextColumn::make('last_activity_at')->label('Última actividad')->dateTime('d-m-Y H:i')->sortable(),
                TextColumn::make('customer.email')->label('Cliente')->placeholder('Visitante sin sesión'),
                TextColumn::make('message_count')->label('Mensajes')->alignEnd(),
                TextColumn::make('handoff_requested_at')->label('Pidió una persona')->dateTime('d-m-Y H:i')->placeholder('—'),
            ])
            ->filters([
                TernaryFilter::make('handoff')->label('Pidió hablar con una persona')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('handoff_requested_at'),
                        false: fn (Builder $query) => $query->whereNull('handoff_requested_at'),
                    ),
            ])
            ->recordActions([
                Action::make('view')->label('Ver')->icon(Heroicon::OutlinedEye)
                    ->modalHeading('Conversación')
                    ->modalDescription(fn () => 'Se borra sola a los '.AiSetting::current()->retention_days.' días sin actividad.')
                    ->modalContent(fn (AiConversation $record) => view('filament.ai.conversation', ['messages' => $record->messages()->get()]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar'),
                DeleteAction::make()->label('Borrar')->modalHeading('Borrar la conversación'),
            ])
            ->emptyStateHeading('Sin conversaciones')
            ->emptyStateDescription('Aparecen cuando los compradores usan el asistente de la tienda.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiConversations::route('/')];
    }
}
