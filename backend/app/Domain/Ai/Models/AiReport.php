<?php

namespace App\Domain\Ai\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lectura de la IA sobre el análisis comercial, con las cifras que se le enviaron. */
class AiReport extends Model
{
    protected $fillable = ['kind', 'period_start', 'period_end', 'snapshot', 'content', 'created_by', 'ai_request_id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'period_start' => 'date', 'period_end' => 'date'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
