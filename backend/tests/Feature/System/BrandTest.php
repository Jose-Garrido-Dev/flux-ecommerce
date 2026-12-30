<?php

namespace Tests\Feature\System;

use App\Domain\System\Mail\SystemAlertMail;
use App\Domain\System\Services\BrandService;
use App\Filament\Pages\BrandSettingsPage;
use App\Models\User;
use App\Support\Labels;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Fase 15: marca de cada cliente (logo, ícono y color del panel) sin tocar el código. */
class BrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(string $role = 'store-admin'): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user;
    }

    public function test_store_admin_sets_logo_icon_and_panel_color(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(BrandSettingsPage::class)
            ->set('data.logo', UploadedFile::fake()->image('logo.png', 800, 200))
            ->set('data.icon', UploadedFile::fake()->image('icono.png', 512, 512))
            ->set('data.panel_color', '#0F766E')
            ->call('save')
            ->assertHasNoFormErrors();

        $brand = app(BrandService::class);
        $this->assertNotNull($brand->media('logo'));
        $this->assertSame(800, $brand->media('logo')->width);
        $this->assertSame('#0f766e', $brand->panelColor());
        Storage::disk('public')->assertExists($brand->media('icon')->path);

        // La tienda recibe rutas públicas, sin ids internos
        $store = $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.brand');
        $this->assertSame($brand->media('logo')->path, $store['logo']['path']);
        $this->assertSame(200, $store['logo']['height']);
        $this->assertNull($store['logo_dark']);
        $this->assertArrayNotHasKey('id', $store['logo']);

        // Los correos llevan el logo en el encabezado
        $html = (new SystemAlertMail([['key' => 'disk', 'label' => 'Poco espacio', 'detail' => 'x', 'color' => 'danger']]))->render();
        $this->assertStringContainsString($brand->media('logo')->path, $html);

        // El panel usa el color, el logo y el ícono
        $panel = Filament::getPanel('admin');
        $this->assertStringContainsString($brand->media('logo')->path, (string) $panel->getBrandLogo());
        $this->assertStringContainsString($brand->media('icon')->path, (string) $panel->getFavicon());
        $this->assertSame('Configuración: marca actualizada', Labels::action('Setting.brand_updated'));
    }

    public function test_without_brand_the_store_shows_its_name_and_default_color(): void
    {
        $store = $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.brand');
        $this->assertSame(['logo' => null, 'logo_dark' => null, 'icon' => null], $store);
        $this->assertSame(BrandService::DEFAULT_PANEL_COLOR, app(BrandService::class)->panelColor());
        $this->assertNull(app(BrandService::class)->url('logo'));
    }

    public function test_invalid_color_is_rejected_and_only_settings_managers_enter(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(BrandSettingsPage::class)
            ->set('data.panel_color', 'rojo')
            ->call('save')
            ->assertHasFormErrors(['panel_color']);

        $this->actingAs($this->admin('marketing'));
        $this->get(BrandSettingsPage::getUrl())->assertForbidden();
    }
}
