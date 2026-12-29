<?php

namespace Tests\Feature\Security;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Fase 13: nadie sube sus propios permisos ni toma la cuenta de un superadministrador. */
class UserManagementSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user;
    }

    public function test_store_admin_cannot_edit_a_super_admin(): void
    {
        $admin = $this->user('store-admin');
        $root = $this->user('super-admin');

        $this->assertFalse($admin->can('update', $root));
        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)->assertTableActionHidden('edit', $root);
    }

    public function test_store_admin_cannot_grant_the_super_admin_role(): void
    {
        $admin = $this->user('store-admin');
        $other = $this->user('sales');
        $super = Role::findByName('super-admin', 'web');

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)
            ->mountTableAction('edit', $other)
            ->setTableActionData(['roles' => [(string) $super->id]])
            ->callMountedTableAction();

        $this->assertFalse($other->fresh()->hasRole('super-admin'));

        // Un cambio de rol permitido sí se guarda
        Livewire::test(ManageUsers::class)
            ->mountTableAction('edit', $other)
            ->setTableActionData(['roles' => [(string) Role::findByName('finance', 'web')->id]])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertTrue($other->fresh()->hasRole('finance'));
    }

    public function test_nobody_changes_their_own_roles_or_status(): void
    {
        $admin = $this->user('store-admin');
        $finance = Role::findByName('finance', 'web');

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)
            ->mountTableAction('edit', $admin)
            ->setTableActionData(['roles' => [(string) $finance->id], 'status' => 'disabled'])
            ->callMountedTableAction();

        $admin->refresh();
        $this->assertSame('active', $admin->status);
        $this->assertTrue($admin->hasRole('store-admin'));
        $this->assertFalse($admin->hasRole('finance'));
    }

    public function test_admin_passwords_need_twelve_characters_with_letters_and_numbers(): void
    {
        $this->actingAs($this->user('super-admin'));

        Livewire::test(ManageUsers::class)
            ->callAction('create', ['name' => 'Ana', 'email' => 'ana@flux.test', 'password' => 'solamenteletras', 'status' => 'active', 'roles' => [(string) Role::findByName('sales', 'web')->id]])
            ->assertHasActionErrors(['password']);

        Livewire::test(ManageUsers::class)
            ->callAction('create', ['name' => 'Ana', 'email' => 'ana@flux.test', 'password' => 'clave-larga-2026', 'status' => 'active', 'roles' => [(string) Role::findByName('sales', 'web')->id]])
            ->assertHasNoActionErrors();

        $this->assertNotNull(User::query()->where('email', 'ana@flux.test')->value('password_changed_at'));
    }

    public function test_disabled_user_is_logged_out_on_next_request(): void
    {
        $user = $this->user('sales');
        $this->actingAs($user)->get('/admin')->assertOk();

        $user->forceFill(['status' => 'disabled'])->save();
        $this->get('/admin')->assertForbidden();
    }
}
