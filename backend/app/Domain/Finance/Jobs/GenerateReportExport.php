<?php

namespace App\Domain\Finance\Jobs;

use App\Domain\Finance\Models\ReportExport;
use App\Domain\Finance\Reports\ReportWriter;
use App\Domain\Finance\Support\Period;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Genera un informe exportado fuera del request (cola en PostgreSQL) y lo deja en storage/app/private/reports. */
class GenerateReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public ReportExport $export) {}

    public function handle(ReportWriter $writer): void
    {
        $export = $this->export->fresh();
        if (! $export || $export->status !== 'queued') {
            return;
        }
        $export->update(['status' => 'processing']);

        $params = $export->params ?? [];
        $period = isset($params['from'], $params['to']) ? Period::between($params['from'], $params['to']) : null;
        if ($period && isset($params['preset'])) {
            $period = new Period($period->start, $period->end, $params['preset']);
        }

        $disk = Storage::disk('local');
        $relative = 'reports/'.$export->uuid.'.'.$export->format;
        $disk->makeDirectory('reports');

        try {
            $rows = $writer->write($export->report, $period, $export->format, $disk->path($relative));
            $export->update(['status' => 'completed', 'rows' => $rows, 'path' => $relative, 'finished_at' => now()]);
        } catch (Throwable $e) {
            Log::error('Informe no generado', ['export' => $export->id, 'error' => $e->getMessage()]);
            $disk->delete($relative);
            $export->update(['status' => 'failed', 'error' => 'No se pudo generar el informe. Revisa el registro del servidor.', 'finished_at' => now()]);
        }
    }

    public function failed(Throwable $e): void
    {
        $this->export->fresh()?->update(['status' => 'failed', 'error' => 'El informe tardó demasiado o falló al generarse.', 'finished_at' => now()]);
    }
}
