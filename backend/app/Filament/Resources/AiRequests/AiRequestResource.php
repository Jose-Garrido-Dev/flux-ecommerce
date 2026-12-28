<?php

namespace App\Filament\Resources\AiRequests;

use App\Domain\Ai\Models\AiRequest;
use App\Filament\Resources\AiRequests\Pages\ManageAiRequests;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Inteligencia → Historial de IA: cada solicitud con tokens, costo estimado y resultado. Sin textos ni datos personales. */
class AiRequestResource extends Resource
{
    protected static ?string $model = AiRequest::class;

    protected static ?string $slug = 'ia/historial';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 35;

    protected static ?string $navigationLabel = 'Historial de IA';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'solicitud de IA';

    protected static ?string $pluralModelLabel = 'Historial de IA';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $tz = config('flux.display_timezone');

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d-m-Y H:i:s')->sortable(),
                TextColumn::make('feature')->label('Función')->formatStateUsing(fn ($state) => AiRequest::FEATURES[$state] ?? $state),
                TextColumn::make('actor_type')->label('Quién')->formatStateUsing(fn ($state) => AiRequest::ACTORS[$state] ?? $state),
                TextColumn::make('model')->label('Modelo')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => AiRequest::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'ok' => 'success', 'blocked' => 'warning', default => 'danger'
                    })
                    ->description(fn (AiRequest $record) => $record->error ? mb_substr($record->error, 0, 80) : null),
                TextColumn::make('input_tokens')->label('Tokens de entrada')->numeric(thousandsSeparator: '.')->alignEnd(),
                TextColumn::make('output_tokens')->label('Tokens de salida')->numeric(thousandsSeparator: '.')->alignEnd(),
                TextColumn::make('tool_calls')->label('Herramientas')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cost_estimate')->label('Costo estimado')->alignEnd()
                    ->formatStateUsing(fn ($state) => '$'.number_format((float) $state, (float) $state < 10 ? 2 : 0, ',', '.')),
                TextColumn::make('duration_ms')->label('Duración')->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn ($state) => number_format($state / 1000, 1, ',', '.').' s')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('feature')->label('Función')->options(AiRequest::FEATURES),
                SelectFilter::make('status')->label('Estado')->options(AiRequest::STATUSES),
                SelectFilter::make('actor_type')->label('Quién')->options(AiRequest::ACTORS),
                Filter::make('dates')->label('Fechas')->schema([
                    DatePicker::make('from')->label('Desde'),
                    DatePicker::make('until')->label('Hasta'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->where('created_at', '<', Carbon::parse($d, $tz)->addDay()->startOfDay()->utc()))),
            ])
            ->emptyStateHeading('Sin solicitudes de IA')
            ->emptyStateDescription('Aquí aparece cada uso de la IA, con sus tokens y costo estimado.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiRequests::route('/')];
    }
}
