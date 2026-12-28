<?php

namespace App\Filament\Pages;

use App\Domain\Finance\Jobs\GenerateReportExport;
use App\Domain\Finance\Models\ReportExport;
use App\Domain\Finance\Reports\ReportCatalog;
use App\Domain\Finance\Support\Period;
use App\Domain\System\Services\AuditLogger;
use App\Filament\Concerns\HasHelpManual;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Finanzas → Informes (17.3): vista previa en pantalla y exportación a Excel, CSV o PDF.
 * La exportación corre en la cola (no bloquea el panel) y el archivo queda en el disco local del servidor;
 * solo quien lo pidió puede descargarlo.
 */
class Reports extends Page implements HasForms
{
    use HasHelpManual, InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 13;

    protected static ?string $navigationLabel = 'Informes';

    protected static ?string $title = 'Informes';

    protected static ?string $slug = 'informes';

    protected string $view = 'filament.pages.reports';

    public const PREVIEW_ROWS = 50;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array{columns: array<string, string>, rows: list<list<mixed>>, totals: ?array, more: bool, label: string, period: ?string}|null */
    public ?array $preview = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(['report' => 'sales_by_period', 'period' => 'this_month', 'format' => 'xlsx']);
    }

    protected function helpManual(): string
    {
        return 'informes';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }

    public function form(Schema $schema): Schema
    {
        $hasPeriod = fn (Get $get) => ReportCatalog::REPORTS[$get('report')]['period'] ?? true;

        return $schema->statePath('data')->columns(4)->components([
            Select::make('report')->label('Informe')->options(array_map(fn ($r) => $r['label'], ReportCatalog::REPORTS))
                ->required()->live()->afterStateUpdated(fn () => $this->preview = null)->columnSpan(2)
                ->helperText(fn (Get $get) => ReportCatalog::REPORTS[$get('report')]['description'] ?? null),
            Select::make('period')->label('Período')->options(Period::PRESETS)->selectablePlaceholder(false)->live()
                ->visible($hasPeriod)->required($hasPeriod),
            Select::make('format')->label('Formato')->options(ReportExport::FORMATS)->required()->selectablePlaceholder(false),
            DatePicker::make('from')->label('Desde')->visible(fn (Get $get) => $hasPeriod($get) && $get('period') === 'custom')
                ->required(fn (Get $get) => $hasPeriod($get) && $get('period') === 'custom'),
            DatePicker::make('to')->label('Hasta')->afterOrEqual('from')->visible(fn (Get $get) => $hasPeriod($get) && $get('period') === 'custom')
                ->required(fn (Get $get) => $hasPeriod($get) && $get('period') === 'custom'),
        ]);
    }

    /** @return array{0: string, 1: ?Period, 2: string} */
    private function selection(): array
    {
        $state = $this->form->getState();
        $report = $state['report'];
        abort_unless(isset(ReportCatalog::REPORTS[$report]), 422);
        $period = null;
        if (ReportCatalog::REPORTS[$report]['period']) {
            try {
                $period = ($state['period'] ?? 'this_month') === 'custom'
                    ? Period::between($state['from'] ?? null, $state['to'] ?? null)
                    : Period::preset($state['period']);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
            }
        }

        return [$report, $period, $state['format'] ?? 'xlsx'];
    }

    public function showPreview(ReportCatalog $catalog): void
    {
        abort_unless(static::canAccess(), 403);
        [$report, $period] = $this->selection();
        $rows = [];
        $more = false;
        foreach ($catalog->rows($report, $period) as $row) {
            if (count($rows) >= self::PREVIEW_ROWS) {
                $more = true;
                break;
            }
            $rows[] = $row;
        }
        $this->preview = [
            'label' => ReportCatalog::label($report), 'period' => $period?->label(),
            'columns' => $catalog->columns($report), 'rows' => $rows,
            'totals' => $more ? null : $catalog->totals($report, $rows), 'more' => $more,
        ];
    }

    public function export(): void
    {
        abort_unless(auth()->user()?->can('reports.export'), 403);
        [$report, $period, $format] = $this->selection();
        abort_unless(isset(ReportExport::FORMATS[$format]), 422);

        $params = $period ? [...$period->toArray(), 'preset' => $period->preset] : [];
        $export = ReportExport::query()->create(['user_id' => auth()->id(), 'report' => $report, 'format' => $format, 'params' => $params]);
        app(AuditLogger::class)->record('ReportExport.exported', $export, [], ['report' => $report, 'format' => $format, ...$params]);
        GenerateReportExport::dispatch($export);

        Notification::make()->success()->title('Informe en preparación')
            ->body('Aparece abajo en «Mis informes exportados». Puedes seguir trabajando mientras se genera.')->send();
    }

    public function download(string $uuid): StreamedResponse
    {
        abort_unless(auth()->user()?->can('reports.export'), 403);
        $export = ReportExport::query()->where('uuid', $uuid)->where('user_id', auth()->id())->where('status', 'completed')->firstOrFail();
        $disk = Storage::disk('local');
        abort_unless($export->path && $disk->exists($export->path), 404);
        app(AuditLogger::class)->record('ReportExport.downloaded', $export, [], ['report' => $export->report, 'format' => $export->format]);

        return $disk->download($export->path, $export->fileName());
    }

    protected function getViewData(): array
    {
        $exports = ReportExport::query()->where('user_id', auth()->id())->latest('id')->limit(15)->get();

        return [
            'exports' => $exports,
            'pending' => $exports->contains(fn ($e) => in_array($e->status, ['queued', 'processing'], true)),
            'canExport' => auth()->user()?->can('reports.export') ?? false,
        ];
    }
}
