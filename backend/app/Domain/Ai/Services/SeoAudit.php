<?php

namespace App\Domain\Ai\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;

/**
 * Revisión SEO sin IA: largo de metatítulos y metadescripciones, y contenido incompleto.
 * Son buenas prácticas para que el texto se vea completo en buscadores; no garantizan posiciones.
 */
class SeoAudit
{
    public const TITLE_MIN = 30;

    public const TITLE_MAX = 60;

    public const DESCRIPTION_MIN = 70;

    public const DESCRIPTION_MAX = 160;

    /** @return list<string> avisos en español; vacío = sin observaciones */
    public static function check(?string $seoTitle, ?string $seoDescription, string $fallbackTitle = '', ?string $fallbackDescription = null): array
    {
        $warnings = [];
        $title = trim((string) ($seoTitle ?: $fallbackTitle));
        $description = trim(strip_tags((string) ($seoDescription ?: $fallbackDescription)));
        $tl = mb_strlen($title);
        $dl = mb_strlen($description);

        if (! filled($seoTitle)) {
            $warnings[] = 'Sin metatítulo propio (se usa el nombre).';
        }
        if ($tl > self::TITLE_MAX) {
            $warnings[] = "Metatítulo largo ({$tl} caracteres): los buscadores suelen cortarlo pasado ".self::TITLE_MAX.'.';
        } elseif ($tl < self::TITLE_MIN) {
            $warnings[] = "Metatítulo corto ({$tl} caracteres): conviene entre ".self::TITLE_MIN.' y '.self::TITLE_MAX.'.';
        }
        if ($dl === 0) {
            $warnings[] = 'Sin metadescripción ni texto de respaldo.';
        } elseif ($dl < self::DESCRIPTION_MIN) {
            $warnings[] = "Metadescripción corta ({$dl} caracteres): conviene entre ".self::DESCRIPTION_MIN.' y '.self::DESCRIPTION_MAX.'.';
        } elseif ($dl > self::DESCRIPTION_MAX) {
            $warnings[] = "Metadescripción larga ({$dl} caracteres): se corta pasado ".self::DESCRIPTION_MAX.'.';
        } elseif (! filled($seoDescription)) {
            $warnings[] = 'Sin metadescripción propia (se usa el resumen).';
        }

        return $warnings;
    }

    /**
     * Registros publicados con observaciones.
     *
     * @return list<array{type: string, type_label: string, id: int, title: string, warnings: list<string>, url: ?string}>
     */
    public function issues(int $limit = 200): array
    {
        $rows = [];
        Product::query()->where('status', 'active')->orderBy('name')
            ->select(['id', 'name', 'slug', 'short_description', 'description', 'seo_title', 'seo_description'])
            ->lazyById(200)->each(function (Product $p) use (&$rows) {
                $warnings = self::check($p->seo_title, $p->seo_description, $p->name, $p->short_description);
                if (! filled($p->short_description)) {
                    $warnings[] = 'Sin descripción corta.';
                }
                if (mb_strlen(trim(strip_tags((string) $p->description))) < 150) {
                    $warnings[] = 'Descripción completa vacía o muy breve (menos de 150 caracteres).';
                }
                if ($warnings) {
                    $rows[] = ['type' => 'product', 'type_label' => 'Producto', 'id' => $p->id, 'title' => $p->name, 'warnings' => $warnings];
                }
            });
        Category::query()->where('status', 'active')->orderBy('name')
            ->select(['id', 'name', 'description', 'seo_title', 'seo_description'])
            ->get()->each(function (Category $c) use (&$rows) {
                $warnings = self::check($c->seo_title, $c->seo_description, $c->name, $c->description);
                if (! filled($c->description)) {
                    $warnings[] = 'Sin descripción de la categoría.';
                }
                if ($warnings) {
                    $rows[] = ['type' => 'category', 'type_label' => 'Categoría', 'id' => $c->id, 'title' => $c->name, 'warnings' => $warnings];
                }
            });
        BlogPost::query()->where('status', 'published')->orderBy('title')
            ->select(['id', 'title', 'excerpt', 'body', 'seo_title', 'seo_description'])
            ->get()->each(function (BlogPost $b) use (&$rows) {
                $warnings = self::check($b->seo_title, $b->seo_description, $b->title, $b->excerpt);
                if (! filled($b->excerpt)) {
                    $warnings[] = 'Sin resumen.';
                }
                if (! preg_match('/^#{2,3}\s/m', (string) $b->body)) {
                    $warnings[] = 'El contenido no tiene subtítulos: cuesta leerlo y entenderlo.';
                }
                if ($warnings) {
                    $rows[] = ['type' => 'blog_post', 'type_label' => 'Artículo del blog', 'id' => $b->id, 'title' => $b->title, 'warnings' => $warnings];
                }
            });

        return array_slice($rows, 0, $limit);
    }
}
