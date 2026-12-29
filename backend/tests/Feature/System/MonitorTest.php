<?php

namespace Tests\Feature\System;

use App\Domain\System\Mail\SystemAlertMail;
use App\Domain\System\Models\SystemHeartbeat;
use App\Domain\System\Services\SystemMonitor;
use App\Filament\Support\DashboardFeed;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Language\SpanishOnlyAdminTest;
use Tests\TestCase;

/** Fase 14: monitoreo del servidor (respaldos, procesos, disco y colas) y avisos por correo. */
class MonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::flush();
        // Disco "sano" para que la prueba no dependa del equipo donde corre
        config(['flux.disk_min_free_percent' => 0, 'flux.disk_min_free_gb' => 0]);
    }

    private function healthy(): void
    {
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');
        $this->artisan('flux:respaldo-registrar', ['estado' => 'ok', '--detalle' => 'backups/prueba'])->assertSuccessful();
    }

    private function keys(): array
    {
        return array_column(app(SystemMonitor::class)->problems(), 'key');
    }

    public function test_everything_ok_after_backup_and_heartbeats(): void
    {
        $this->healthy();

        $this->assertSame([], $this->keys());
        $this->artisan('flux:monitorear')->expectsOutput('Todo en orden.')->assertSuccessful();
    }

    public function test_missing_old_and_failed_backups_are_detected(): void
    {
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');
        $this->assertSame(['backup_missing'], $this->keys());

        $this->artisan('flux:respaldo-registrar', ['estado' => 'ok'])->assertSuccessful();
        $this->assertSame([], $this->keys());

        $this->travel(27)->hours();
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');
        $this->assertSame(['backup_old'], $this->keys());

        $this->artisan('flux:respaldo-registrar', ['estado' => 'fallido', '--detalle' => 'disco lleno'])->assertSuccessful();
        $this->assertSame(['backup_failed'], $this->keys());

        // Un respaldo exitoso posterior limpia el aviso
        $this->travel(1)->minutes();
        $this->artisan('flux:respaldo-registrar', ['estado' => 'ok'])->assertSuccessful();
        $this->assertSame([], $this->keys());

        $this->artisan('flux:respaldo-registrar', ['estado' => 'raro'])->assertFailed();
    }

    public function test_stopped_processes_late_queue_failed_jobs_and_low_disk(): void
    {
        $this->healthy();
        $this->travel(5)->minutes();
        SystemHeartbeat::beat('scheduler');
        $this->assertSame(['background'], $this->keys());
        SystemHeartbeat::beat('worker');

        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
            'available_at' => now()->subMinutes(30)->getTimestamp(), 'created_at' => now()->subMinutes(30)->getTimestamp()]);
        DB::table('failed_jobs')->insert(['uuid' => 'a1', 'connection' => 'database', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        config(['flux.disk_min_free_percent' => 101]);

        $this->assertEqualsCanonicalizing(['queue', 'failed_jobs', 'disk'], $this->keys());
    }

    public function test_alert_email_goes_to_system_users_once_per_period(): void
    {
        Mail::fake();
        config(['flux.alert_email' => 'Soporte@Agencia.cl']);
        $admin = User::factory()->create(['status' => 'active', 'email' => 'admin@tienda.cl']);
        $admin->assignRole('super-admin');
        $seller = User::factory()->create(['status' => 'active', 'email' => 'ventas@tienda.cl']);
        $seller->assignRole('store-admin');
        User::factory()->create(['status' => 'disabled', 'email' => 'antiguo@tienda.cl'])->assignRole('super-admin');
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');

        $this->artisan('flux:monitorear')->assertFailed();
        $this->artisan('flux:monitorear')->assertFailed();

        Mail::assertSentCount(1);
        Mail::assertSent(SystemAlertMail::class, function (SystemAlertMail $mail) use ($seller) {
            $to = array_column($mail->to, 'address');

            return in_array('admin@tienda.cl', $to, true) && in_array('soporte@agencia.cl', $to, true)
                && ! in_array('antiguo@tienda.cl', $to, true)
                && ($seller->can('system.view') === in_array('ventas@tienda.cl', $to, true))
                && $mail->problems[0]['key'] === 'backup_missing';
        });

        // Pasado el periodo de repetición, vuelve a avisar
        $this->travel(7)->hours();
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');
        $this->artisan('flux:monitorear')->assertFailed();
        Mail::assertSentCount(2);

        // --sin-correo solo informa
        $this->travel(7)->hours();
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');
        $this->artisan('flux:monitorear', ['--sin-correo' => true])->assertFailed();
        Mail::assertSentCount(2);
    }

    public function test_dashboard_shows_backup_alert_to_system_users_only(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super-admin');
        SystemHeartbeat::beat('scheduler');
        SystemHeartbeat::beat('worker');

        $labels = array_column(app(DashboardFeed::class)->alerts($admin), 'label');
        $this->assertContains('No hay respaldos registrados', $labels);

        $support = User::factory()->create(['status' => 'active']);
        $support->assignRole('customer-service');
        $this->assertNotContains('No hay respaldos registrados', array_column(app(DashboardFeed::class)->alerts($support), 'label'));

        $this->artisan('flux:respaldo-registrar', ['estado' => 'ok'])->assertSuccessful();
        $this->assertNotContains('No hay respaldos registrados', array_column(app(DashboardFeed::class)->alerts($admin), 'label'));
    }

    public function test_alert_email_is_in_spanish(): void
    {
        $html = (new SystemAlertMail([
            ['key' => 'disk', 'label' => 'Poco espacio en disco', 'detail' => 'Quedan 1,5 GB libres (4,0 %).', 'color' => 'danger'],
            ['key' => 'backup_old', 'label' => 'Respaldo atrasado', 'detail' => 'El último respaldo es de ayer.', 'color' => 'danger'],
        ]))->render();

        $this->assertStringContainsString('Respaldo atrasado', $html);
        $this->assertSame([], SpanishOnlyAdminTest::englishFragments($html));
        $this->assertStringNotContainsString('Laravel', $html);
    }
}
