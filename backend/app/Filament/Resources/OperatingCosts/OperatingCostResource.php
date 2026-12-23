<?php

namespace App\Filament\Resources\OperatingCosts;

use App\Domain\Finance\Models\OperatingCost;
use App\Domain\Finance\Support\Period;
use App\Filament\Resources\OperatingCosts\Pages\ManageOperatingCosts;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Finanzas → Costos operativos (17.2): arriendo, publicidad, software, remuneraciones u otros, en pesos sin IVA. */
class OperatingCostResource extends Resource
{
    protected static ?string $model = OperatingCost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 11;

    protected static ?string $navigationLabel = 'Costos operativos';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'costo operativo';

    protected static ?string $pluralModelLabel = 'Costos operativos';

    protected static ?string $recordTitleAttribute = 'description';

    protected static ?string $slug = 'costos-operativos';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('category')->label('Tipo')->options(OperatingCost::CATEGORIES)->required(),
            DatePicker::make('incurred_on')->label('Fecha')->required()->default(fn () => Period::now()->toDateString())
                ->helperText('El costo se suma al período que incluye esta fecha.'),
            TextInput::make('description')->label('Descripción')->required()->maxLength(150)->columnSpanFull()
                ->placeholder('Arriendo bodega diciembre'),
            TextInput::make('amount')->label('Monto sin IVA')->required()->integer()->minValue(1)->maxValue(10_000_000_000)->prefix('$'),
            Textarea::make('notes')->label('Notas')->rows(2)->maxLength(1000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('incurred_on', 'desc')
            ->columns([
                TextColumn::make('incurred_on')->label('Fecha')->date('d-m-Y')->sortable(),
                TextColumn::make('category')->label('Tipo')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => OperatingCost::CATEGORIES[$state] ?? $state),
                TextColumn::make('description')->label('Descripción')->searchable()->wrap(),
                TextColumn::make('amount')->label('Monto sin IVA')->alignEnd()->sortable()
                    ->formatStateUsing(fn (int $state) => '$'.number_format($state, 0, ',', '.'))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => '$'.number_format((int) $state, 0, ',', '.'))),
                TextColumn::make('author.name')->label('Registrado por')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->label('Tipo')->options(OperatingCost::CATEGORIES),
                Filter::make('dates')->label('Fechas')
                    ->schema([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('until')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('incurred_on', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('incurred_on', '<=', $date))),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalHeading('Eliminar costo')->modalDescription('El costo deja de sumarse en el panel financiero y los informes. Queda registrado en auditoría.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOperatingCosts::route('/')];
    }
}
