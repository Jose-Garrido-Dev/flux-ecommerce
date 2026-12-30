<?php

namespace Tests\Feature\System;

use App\Domain\System\Models\AuditLog;
use App\Domain\System\Services\SettingsRepository;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Fase 15: comandos que usa infra/scripts/instalar.sh en una tienda nueva. */
class InstallCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        putenv('FLUX_ADMIN_PASSWORD');
        parent::tearDown();
    }

    public function test_install_sets_store_name_and_contact_email_once(): void
    {
        $this->artisan('flux:instalar', ['--tienda' => 'Casa Nórdica', '--correo-contacto' => 'Ventas@CasaNordica.cl'])
            ->expectsOutputToContain('Datos de la tienda cargados')
            ->assertSuccessful();

        $settings = app(SettingsRepository::class);
        $this->assertSame('Casa Nórdica', $settings->get('business', 'store_name'));
        $this->assertSame('ventas@casanordica.cl', $settings->get('business', 'contact_email'));
        $this->assertTrue(AuditLog::where('action', 'Setting.installed')->exists());

        // Repetir no pisa lo que el dueño ya cambió en el panel
        $settings->putMany('business', ['store_name' => 'Casa Nórdica Chile']);
        $this->artisan('flux:instalar', ['--tienda' => 'Otro nombre', '--correo-contacto' => 'otro@ejemplo.cl'])
            ->expectsOutputToContain('no se cambió nada')
            ->assertSuccessful();
        $this->assertSame('Casa Nórdica Chile', $settings->get('business', 'store_name'));

        $this->artisan('flux:instalar', ['--tienda' => 'Otro nombre', '--reemplazar' => true])->assertSuccessful();
        $this->assertSame('Otro nombre', $settings->get('business', 'store_name'));
        $this->assertSame('ventas@casanordica.cl', $settings->get('business', 'contact_email'));
    }

    public function test_install_validates_input(): void
    {
        $this->artisan('flux:instalar', ['--tienda' => ''])->assertFailed();
        $this->artisan('flux:instalar', ['--tienda' => 'Tienda', '--correo-contacto' => 'no-es-correo'])->assertFailed();
        $this->assertNull(app(SettingsRepository::class)->get('business', 'store_name'));
    }

    public function test_admin_command_creates_store_admin_with_password_from_environment(): void
    {
        putenv('FLUX_ADMIN_PASSWORD=clave-larga-de-prueba');

        $this->artisan('flux:admin', ['--name' => 'Dueña', '--email' => 'duena@tienda.cl', '--rol' => 'store-admin'])
            ->expectsOutputToContain('Usuario creado (store-admin)')
            ->assertSuccessful();

        $user = User::where('email', 'duena@tienda.cl')->firstOrFail();
        $this->assertTrue($user->hasRole('store-admin'));
        $this->assertFalse($user->hasRole('super-admin'));
        $this->assertTrue(Hash::check('clave-larga-de-prueba', $user->password));
    }

    public function test_admin_command_defaults_to_super_admin_and_rejects_other_roles(): void
    {
        $this->artisan('flux:admin', ['--name' => 'Equipo', '--email' => 'equipo@agencia.cl', '--password' => 'otra-clave-larga-1'])
            ->assertSuccessful();
        $this->assertTrue(User::where('email', 'equipo@agencia.cl')->firstOrFail()->hasRole('super-admin'));

        $this->artisan('flux:admin', ['--name' => 'X', '--email' => 'x@agencia.cl', '--password' => 'otra-clave-larga-1', '--rol' => 'marketing'])
            ->assertFailed();
        $this->assertFalse(User::where('email', 'x@agencia.cl')->exists());
    }
}
