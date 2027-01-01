<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceCapacityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_fill_the_last_seat_but_further_creation_returns_422(): void
    {
        $this->assignPlanWithLimit(2);
        $this->actingAs($this->createAdministrator(), 'sanctum');
        User::factory()->create(['account_status' => AccountStatus::Suspended]);

        $this->postJson(route('api.v1.users.store'), $this->newUser('last-seat@example.test'))->assertCreated();
        $this->postJson(route('api.v1.users.store'), $this->newUser('over-limit@example.test'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.workspace.0', 'This workspace has reached its active member limit.');

        $this->assertDatabaseHas('users', ['email' => 'last-seat@example.test', 'account_status' => 'active']);
        $this->assertDatabaseMissing('users', ['email' => 'over-limit@example.test']);
    }

    public function test_public_registration_returns_422_when_the_workspace_is_full(): void
    {
        config(['auth.allow_registration' => true]);
        $this->assignPlanWithLimit(1);
        User::factory()->create();

        $this->postJson(route('api.v1.auth.register'), $this->newUser('registrant@example.test'))
            ->assertUnprocessable()->assertJsonValidationErrors('workspace');

        $this->assertDatabaseMissing('users', ['email' => 'registrant@example.test']);
    }

    public function test_invitation_remains_pending_when_acceptance_would_exceed_the_limit(): void
    {
        $this->assignPlanWithLimit(1);
        $token = Str::random(64);
        $invitation = UserInvitation::factory()->create(['token_hash' => hash('sha256', $token)]);

        $this->postJson(route('api.v1.invitations.accept'), [
            ...$this->newUser($invitation->email),
            'token' => $token,
        ])->assertUnprocessable()->assertJsonValidationErrors('workspace');

        $this->assertDatabaseHas('user_invitations', ['id' => $invitation->id, 'status' => 'pending']);
        $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
    }

    public function test_both_activation_endpoints_return_422_until_a_seat_opens(): void
    {
        $this->assignPlanWithLimit(2);
        $this->actingAs($this->createAdministrator(), 'sanctum');
        $activeMember = User::factory()->create();
        $suspendedMember = User::factory()->create(['account_status' => AccountStatus::Suspended]);

        $this->postJson(route('api.v1.users.activate', $suspendedMember->id))
            ->assertUnprocessable()->assertJsonValidationErrors('workspace');
        $this->putJson(route('api.v1.users.update', $suspendedMember->id), ['account_status' => 'active'])
            ->assertUnprocessable()->assertJsonValidationErrors('workspace');
        $this->assertDatabaseHas('users', ['id' => $suspendedMember->id, 'account_status' => 'suspended']);

        $this->putJson(route('api.v1.users.update', $activeMember->id), ['account_status' => 'active'])->assertOk();
        $this->postJson(route('api.v1.users.deactivate', $activeMember->id))->assertOk();
        $this->postJson(route('api.v1.users.activate', $suspendedMember->id))->assertOk();

        $this->assertDatabaseHas('users', ['id' => $suspendedMember->id, 'account_status' => 'active']);
    }

    private function assignPlanWithLimit(int $limit): void
    {
        $plan = DB::table('plans')->where('slug', 'team');
        $plan->update(['member_limit' => $limit]);

        DB::table('workspace_installations')->insert([
            'id' => 1,
            'name' => 'Workspace with a member limit',
            'plan_id' => $plan->value('id'),
        ]);
    }

    private function createAdministrator(): User
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', UserRole::SystemAdmin->value)->sole());

        return $admin;
    }

    /**
     * @return array{name: string, email: string, password: string, password_confirmation: string}
     */
    private function newUser(string $email): array
    {
        return [
            'name' => 'New Member',
            'email' => $email,
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ];
    }
}
