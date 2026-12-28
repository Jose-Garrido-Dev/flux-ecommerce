<?php

namespace App\Domain\Ai\Models;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Texto propuesto por la IA. Nunca se escribe solo: queda pendiente hasta que una persona lo aplica
 * (en el formulario, y luego guarda) o lo acepta desde la lista de sugerencias.
 */
class AiSuggestion extends Model
{
    public const STATUSES = ['pending' => 'Pendiente', 'accepted' => 'Aplicada', 'rejected' => 'Descartada'];

    public const TARGETS = [
        'product' => ['model' => Product::class, 'label' => 'Producto', 'title' => 'name'],
        'category' => ['model' => Category::class, 'label' => 'Categoría', 'title' => 'name'],
        'blog_post' => ['model' => BlogPost::class, 'label' => 'Artículo del blog', 'title' => 'title'],
    ];

    public const FIELDS = [
        'description' => 'Descripción',
        'short_description' => 'Descripción corta',
        'seo_title' => 'Metatítulo',
        'seo_description' => 'Metadescripción',
        'excerpt' => 'Resumen',
        'body' => 'Contenido',
    ];

    protected $fillable = [
        'target_type', 'target_id', 'field', 'kind', 'current_value', 'suggested_value', 'status',
        'requested_by', 'reviewed_by', 'reviewed_at', 'ai_request_id',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function target(): ?Model
    {
        $class = self::TARGETS[$this->target_type]['model'] ?? null;

        return $class && $this->target_id ? $class::query()->find($this->target_id) : null;
    }

    public function targetTitle(): string
    {
        $target = $this->target();
        $attr = self::TARGETS[$this->target_type]['title'] ?? 'name';

        return $target ? (string) $target->{$attr} : 'Registro sin guardar o eliminado';
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function markReviewed(string $status, ?int $userId): void
    {
        $this->forceFill(['status' => $status, 'reviewed_by' => $userId, 'reviewed_at' => now()])->save();
    }
}
