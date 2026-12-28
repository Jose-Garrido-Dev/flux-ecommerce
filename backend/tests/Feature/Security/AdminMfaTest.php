<?php

namespace Tests\Feature\Security;

use App\Domain\System\Models\AuditLog;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Fase 13: verificación en dos pasos del panel. */
class AdminMfaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['flux.admin_mfa' => 'sensitive']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function user(string $role, bool $withMfa = false, string $password = 'clave-segura-123'): User
    {
        $user = User::factory()->create(['status' => 'active', 'password' => $password]);
        $user->assignRole($role);
        if ($withMfa) {
            $user->saveAppAuthenticationSecret(app(Google2FA::class)->generateSecretKey(32));
        }

        return $user->fresh();
    }

    /** Cada petición como un usuario distinto, con sesión limpia */
    private function as(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function setUpUrl(): string
    {
        return Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl();
    }

    public function test_sensitive_roles_must_set_up_two_steps_before_using_the_panel(): void
    {
        foreach (['super-admin', 'store-admin', 'finance'] as $role) {
            $this->as($this->user($role))->get('/admin')->assertRedirect($this->setUpUrl());
            $this->as($this->user($role))->get('/admin/orders')->assertRedirect($this->setUpUrl());
        }
    }

    public function test_roles_without_money_or_access_permissions_may_skip_it(): void
    {
        foreach (['sales', 'logistics', 'customer-service', 'inventory'] as $role) {
            $this->as($this->user($role))->get('/admin')->assertOk();
        }
    }

    public function test_once_configured_the_panel_opens(): void
    {
        $this->actingAs($this->user('finance', withMfa: true))->get('/admin')->assertOk();
    }

    public function test_mode_all_requires_it_for_everyone_and_off_for_nobody(): void
    {
        config(['flux.admin_mfa' => 'all']);
        $this->actingAs($this->user('sales'))->get('/admin')->assertRedirect($this->setUpUrl());

        config(['flux.admin_mfa' => 'off']);
        $this->as($this->user('super-admin'))->get('/admin')->assertOk();
    }

    public function test_set_up_page_is_reachable_and_in_spanish(): void
    {
        $this->actingAs($this->user('finance'))->get($this->setUpUrl())
            ->assertOk()->assertSee('verificación en dos pasos', false);
    }

    public function test_secret_and_recovery_codes_are_encrypted_hidden_and_not_audited(): void
    {
        $user = $this->user('finance');
        $secret = app(Google2FA::class)->generateSecretKey(32);
        $user->saveAppAuthenticationSecret($secret);
        $user->saveAppAuthenticationRecoveryCodes(['codigo-uno', 'codigo-dos']);

        $raw = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotSame($secret, $raw->app_authentication_secret);
        $this->assertStringNotContainsString($secret, (string) $raw->app_authentication_secret);
        $this->assertStringNotContainsString('codigo-uno', (string) $raw->app_authentication_recovery_codes);
        $this->assertSame($secret, $user->fresh()->getAppAuthenticationSecret());

        $this->assertArrayNotHasKey('app_authentication_secret', $user->fresh()->toArray());

        $logs = AuditLog::query()->where('auditable_type', User::class)->where('auditable_id', $user->id)->get();
        $this->assertNotEmpty($logs);
        $this->assertStringNotContainsString($secret, $logs->toJson());
        $this->assertStringNotContainsString('codigo-uno', $logs->toJson());
    }

    public function test_login_asks_for_the_code_and_rejects_a_wrong_or_reused_one(): void
    {
        $user = $this->user('finance', withMfa: true);
        $secret = $user->getAppAuthenticationSecret();

        $login = Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'clave-segura-123')
            ->call('authenticate');
        $this->assertGuest();
        $this->assertNotNull($login->get('userUndertakingMultiFactorAuthentication'));

        $login->set('data.multiFactor.app.code', '000000')->call('authenticate')
            ->assertHasErrors();
        $this->assertGuest();

        $code = app(AppAuthentication::class)->getCurrentCode($user, $secret);
        $login->set('data.multiFactor.app.code', $code)->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(AuditLog::query()->where('action', 'User.login')->where('auditable_id', $user->id)->exists());

        // El mismo código no sirve dos veces
        auth()->logout();
        Livewire::test(Login::class)
            ->set('data.email', $user->email)->set('data.password', 'clave-segura-123')->call('authenticate')
            ->set('data.multiFactor.app.code', $code)->call('authenticate')->assertHasErrors();
        $this->assertGuest();
    }

    public function test_failed_logins_are_audited(): void
    {
        $user = $this->user('sales');

        Livewire::test(Login::class)
            ->set('data.email', $user->email)->set('data.password', 'incorrecta-999')->call('authenticate')
            ->assertHasErrors();

        $log = AuditLog::query()->where('action', 'User.login_failed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('failure', $log->result);
        $this->assertStringNotContainsString('incorrecta-999', json_encode($log->new_values));
    }

    public function test_admin_can_reset_another_users_two_steps_and_it_is_audited(): void
    {
        config(['flux.admin_mfa' => 'off']);
        $admin = $this->user('store-admin');
        $finance = $this->user('finance', withMfa: true);

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)->callTableAction('reset_mfa', $finance);

        $this->assertNull($finance->fresh()->getAppAuthenticationSecret());
        $this->assertTrue(AuditLog::query()->where('action', 'User.mfa_reset')->where('auditable_id', $finance->id)->exists());
    }
}
