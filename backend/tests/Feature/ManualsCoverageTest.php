<?php

namespace Tests\Feature;

use App\Filament\Concerns\HasHelpManual;
use Filament\Facades\Filament;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/** Fase 13: toda pantalla del panel tiene su "Manual de uso" y el archivo existe. */
class ManualsCoverageTest extends TestCase
{
    public function test_every_admin_page_has_a_manual(): void
    {
        $panel = Filament::getPanel('admin');
        $classes = $panel->getPages();
        foreach ($panel->getResources() as $resource) {
            foreach ($resource::getPages() as $registration) {
                $classes[] = $registration->getPage();
            }
        }

        $missing = [];
        foreach (array_unique($classes) as $class) {
            if (! in_array(HasHelpManual::class, class_uses_recursive($class), true)) {
                $missing[] = "$class no tiene botón de manual";

                continue;
            }
            $method = new ReflectionMethod($class, 'helpManual');
            $slug = $method->invoke((new ReflectionClass($class))->newInstanceWithoutConstructor());
            $path = resource_path("help/$slug.md");
            if (! is_file($path)) {
                $missing[] = "$class: falta resources/help/$slug.md";
            } elseif (mb_strlen(file_get_contents($path)) < 400) {
                $missing[] = "$class: el manual $slug.md está incompleto";
            }
        }

        $this->assertSame([], $missing, implode("\n", $missing));
        $this->assertGreaterThan(60, count(array_unique($classes)));
    }
}
