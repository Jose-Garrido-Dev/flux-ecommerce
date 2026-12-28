<?php

namespace App\Domain\Finance\Models;

use App\Domain\System\Concerns\Auditable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Otro costo del negocio (17.2). Monto en pesos sin IVA, imputado al día en que se incurrió. */
class OperatingCost extends Model
{
    use Auditable;

    public const CATEGORIES = [
        'packaging' => 'Embalaje', 'marketing' => 'Publicidad y marketing', 'rent' => 'Arriendo',
        'salaries' => 'Remuneraciones', 'software' => 'Software y suscripciones', 'services' => 'Servicios básicos',
        'other' => 'Otro',
    ];

    protected $fillable = ['category', 'description', 'amount', 'incurred_on', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'incurred_on' => 'date'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
