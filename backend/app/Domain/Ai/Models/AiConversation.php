<?php

namespace App\Domain\Ai\Models;

use App\Domain\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conversación del asistente de la tienda. El navegador guarda un token; aquí solo su hash. */
class AiConversation extends Model
{
    protected $fillable = ['uuid', 'token_hash', 'channel', 'customer_id', 'ip_hash', 'message_count', 'handoff_requested_at', 'last_activity_at'];

    protected function casts(): array
    {
        return ['handoff_requested_at' => 'datetime', 'last_activity_at' => 'datetime', 'message_count' => 'integer'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
