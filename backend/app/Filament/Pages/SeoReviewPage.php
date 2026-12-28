<?php

namespace App\Filament\Pages;

use App\Domain\Ai\Services\SeoAudit;
use App\Filament\Concerns\HasHelpManual;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Products\ProductResource;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Inteligencia → Revisión SEO (19.4): largo de metatítulos y metadescripciones y contenido incompleto. Sin IA. */
class SeoReviewPage extends Page
{
    use HasHelpManual;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Inteligencia';

    protected static ?int $navigationSort = 34;

    protected static ?string $navigationLabel = 'Revisión SEO';

    protected static ?string $title = 'Revisión SEO';

    protected static ?string $slug = 'ia/revision-seo';

    protected string $view = 'filament.ai.seo-review';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.view') ?? false;
    }

    protected function helpManual(): string
    {
        return 'revision-seo';
    }

    protected function getHeaderActions(): array
    {
        return [$this->helpManualAction()];
    }

    protected function getViewData(): array
    {
        $rows = array_map(fn ($r) => [...$r, 'url' => match ($r['type']) {
            'product' => ProductResource::getUrl('edit', ['record' => $r['id']]),
            'category' => CategoryResource::getUrl('edit', ['record' => $r['id']]),
            'blog_post' => BlogPostResource::getUrl('edit', ['record' => $r['id']]),
        }], app(SeoAudit::class)->issues());

        return ['rows' => $rows];
    }
}
