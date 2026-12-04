<?php

namespace Tests\Feature\Admin;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function userWithRole(Role $role): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->assignRole($role->value));
    }

    public function test_every_role_and_permission_is_seeded(): void
    {
        $this->assertDatabaseCount('roles', count(Role::cases()));
        $this->assertDatabaseCount('permissions', count(Permission::cases()));
    }

    public function test_super_admin_passes_every_permission_check(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);

        foreach (Permission::cases() as $permission) {
            $this->assertTrue($admin->can($permission->value), $permission->value);
        }
    }

    public function test_field_judge_only_gets_field_entry(): void
    {
        $judge = $this->userWithRole(Role::FieldJudge);

        $this->assertTrue($judge->can(Permission::ResultsEnterField->value));
        $this->assertFalse($judge->can(Permission::ResultsPublish->value));
        $this->assertFalse($judge->can(Permission::UsersManage->value));
    }

    public function test_guests_are_redirected_from_users_page(): void
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_officials_without_permission_cannot_open_users_page(): void
    {
        $this->actingAs($this->userWithRole(Role::Timekeeper))
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_meet_director_can_list_users(): void
    {
        $this->actingAs($this->userWithRole(Role::MeetDirector))
            ->get(route('admin.users.index'))
            ->assertOk();
    }

    public function test_meet_director_can_create_an_official(): void
    {
        $director = $this->userWithRole(Role::MeetDirector);

        $this->actingAs($director)
            ->post(route('admin.users.store'), [
                'name' => 'Tendai Moyo',
                'email' => 'tendai@example.test',
                'phone' => '+263770000000',
                'password' => 'a-strong-test-password',
                'password_confirmation' => 'a-strong-test-password',
                'roles' => [Role::FieldJudge->value, Role::Timekeeper->value],
            ])
            ->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'tendai@example.test')->firstOrFail();

        $this->assertTrue($user->hasAllRoles([Role::FieldJudge->value, Role::Timekeeper->value]));
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);

        $activity = Activity::query()->where('log_name', 'users')->latest('id')->firstOrFail();
        $this->assertTrue($activity->causer->is($director));
        $this->assertTrue($activity->subject->is($user));
    }

    public function test_meet_director_cannot_grant_super_admin(): void
    {
        $this->actingAs($this->userWithRole(Role::MeetDirector))
            ->post(route('admin.users.store'), [
                'name' => 'Sneaky',
                'email' => 'sneaky@example.test',
                'password' => 'a-strong-test-password',
                'password_confirmation' => 'a-strong-test-password',
                'roles' => [Role::SuperAdmin->value],
            ])
            ->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.test']);
    }

    public function test_meet_director_cannot_edit_a_super_admin(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);

        $this->actingAs($this->userWithRole(Role::MeetDirector))
            ->get(route('admin.users.edit', $admin))
            ->assertForbidden();
    }

    public function test_admin_cannot_switch_off_their_own_account(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'is_active' => '0',
                'roles' => [Role::SuperAdmin->value],
            ])
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_cannot_remove_their_own_super_admin_role(): void
    {
        $admin = $this->userWithRole(Role::SuperAdmin);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'is_active' => '1',
                'roles' => [Role::MeetDirector->value],
            ])
            ->assertSessionHasErrors('roles');

        $this->assertTrue($admin->fresh()->isSuperAdmin());
    }

    public function test_switching_off_an_account_blocks_sign_in(): void
    {
        $judge = $this->userWithRole(Role::FieldJudge);

        $this->actingAs($this->userWithRole(Role::MeetDirector))
            ->put(route('admin.users.update', $judge), [
                'name' => $judge->name,
                'email' => $judge->email,
                'is_active' => '0',
                'roles' => [Role::FieldJudge->value],
            ])
            ->assertRedirect(route('admin.users.index'));

        auth()->logout();

        $this->post(route('login.store'), [
            'email' => $judge->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_switched_off_user_is_signed_out_on_their_next_request(): void
    {
        $judge = $this->userWithRole(Role::FieldJudge);
        $judge->forceFill(['is_active' => false])->save();

        $this->actingAs($judge)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_delete_rules_for_staff_accounts(): void
    {
        $director = $this->userWithRole(Role::MeetDirector);
        $super = $this->userWithRole(Role::SuperAdmin);
        $judge = $this->userWithRole(Role::FieldJudge);

        // Nobody deletes themselves here.
        $this->actingAs($director)->delete(route('admin.users.destroy', $director))->assertForbidden();

        // Only a Super Admin can delete a Super Admin.
        $this->actingAs($director)->delete(route('admin.users.destroy', $super))->assertForbidden();

        $this->actingAs($director)->delete(route('admin.users.destroy', $judge))
            ->assertRedirect(route('admin.users.index'));
        $this->assertModelMissing($judge);
        $this->assertTrue(Activity::query()->where('event', 'deleted')->where('log_name', 'users')->exists());

        $this->actingAs($super)->delete(route('admin.users.destroy', $director))->assertRedirect();
        $this->assertModelMissing($director);
    }
}
