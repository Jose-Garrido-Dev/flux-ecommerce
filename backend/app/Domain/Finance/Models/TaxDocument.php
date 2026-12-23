<?php

namespace App\Domain\Finance\Models;

use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento tributario de un pedido (17.4), para una integración futura con un emisor certificado ante el SII.
 * La plataforma NO emite documentos válidos: esta tabla queda vacía hasta que exista un emisor real y probado.
 */
class TaxDocument extends Model
{
    protected $fillable = ['order_id', 'provider', 'type', 'folio', 'status', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
