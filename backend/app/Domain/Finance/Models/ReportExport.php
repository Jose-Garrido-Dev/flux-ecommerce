<?php

namespace App\Domain\Finance\Models;

use App\Domain\Finance\Reports\ReportCatalog;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Informe exportado en segundo plano. El archivo queda en el disco local (carpeta privada) y solo lo descarga quien lo pidió. */
class ReportExport extends Model
{
    use HasUuids;

    public const STATUSES = ['queued' => 'En cola', 'processing' => 'Generando', 'completed' => 'Listo', 'failed' => 'Falló'];

    public const FORMATS = ['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'];

    protected $fillable = ['user_id', 'report', 'format', 'params', 'status', 'rows', 'path', 'error', 'finished_at'];

    protected $attributes = ['status' => 'queued'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['params' => 'array', 'finished_at' => 'datetime', 'rows' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fileName(): string
    {
        $from = $this->params['from'] ?? null;
        $to = $this->params['to'] ?? null;
        $range = $from && $to ? "_{$from}_{$to}" : '_'.$this->created_at?->format('Y-m-d');

        return 'informe_'.Str::slug(ReportCatalog::label($this->report)).$range.'.'.$this->format;
    }
}
