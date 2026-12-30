<?php

namespace App\Domain\System\Services;

use App\Domain\Catalog\Models\Media;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Marca de la tienda (Fase 15): logo, logo para fondo oscuro, ícono y color del panel.
 * Se guarda en la configuración (grupo "brand"), fuera del código, para que cada cliente
 * tenga su marca sin tocar el núcleo. Lo usan la tienda (API), el panel y los correos.
 */
class BrandService
{
    public const DEFAULT_PANEL_COLOR = '#4f46e5';

    public const FIELDS = ['logo', 'logo_dark', 'icon', 'panel_color'];

    public function __construct(private SettingsRepository $settings) {}

    /** @return array<string, mixed> */
    public function settings(): array
    {
        try {
            return Schema::hasTable('settings') ? $this->settings->group('brand') : [];
        } catch (Throwable) {
            // Durante la instalación la base aún puede no existir
            return [];
        }
    }

    public function media(string $field): ?Media
    {
        $id = $this->settings()[$field] ?? null;

        return $id ? Media::query()->find($id) : null;
    }

    /** URL absoluta de una imagen de la marca (correos y panel). */
    public function url(string $field): ?string
    {
        $media = $this->media($field);

        return $media ? url($media->url()) : null;
    }

    public function panelColor(): string
    {
        $color = (string) ($this->settings()['panel_color'] ?? '');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : self::DEFAULT_PANEL_COLOR;
    }

    /** Lo que ve la tienda: rutas públicas y tamaños, nunca ids internos. */
    public function publicBrand(): array
    {
        $item = fn (string $field) => ($m = $this->media($field)) ? $m->toPublicArray() : null;

        return [
            'logo' => $item('logo'),
            'logo_dark' => $item('logo_dark'),
            'icon' => $item('icon'),
        ];
    }
}
