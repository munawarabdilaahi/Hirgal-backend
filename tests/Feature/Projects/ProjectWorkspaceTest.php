<?php

namespace Tests\Feature\Projects;

use App\Enums\ProjectMemberRole;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);

        $this->owner = $this->userWithRole(UserRole::ProjectManager);
        $this->member = $this->userWithRole(UserRole::Member);
        $this->project = Project::factory()->create(['owner_id' => $this->owner->id]);
        $this->join($this->owner, ProjectMemberRole::Owner);
        $this->join($this->member, ProjectMemberRole::Member);
    }

    public function test_progress_leaves_out_cancelled_tasks_and_judges_overdue_in_the_actors_time_zone(): void
    {
        $this->travelTo('2026-12-30 22:30:00');
        $this->owner->update(['timezone' => 'Africa/Mogadishu']);
        foreach (['done' => '2026-12-01', 'cancelled' => '2026-12-01', 'todo' => '2026-12-30', 'in_progress' => '2026-12-31'] as $status => $dueDate) {
            $this->task(['status' => $status, 'due_date' => $dueDate]);
        }
        Sanctum::actingAs($this->owner);

        // It is already 31 December in Mogadishu, so the task due on the 30th is overdue.
        $expected = ['done' => 1, 'open' => 2, 'overdue' => 1];
        $this->getJson("/api/v1/projects/{$this->project->uuid}")->assertOk()->assertJsonPath('data.progress', $expected);
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.progress', $expected);
    }

    public function test_project_activity_shows_what_changed_and_who_changed_it(): void
    {
        $elsewhere = Project::factory()->create(['owner_id' => $this->owner->id]);
        Sanctum::actingAs($this->owner);
        $uuid = $this->postJson("/api/v1/projects/{$this->project->uuid}/tasks", ['title' => 'Write brief'])->assertCreated()->json('data.uuid');
        $this->putJson("/api/v1/tasks/{$uuid}", ['status' => 'in_progress'])->assertOk();
        $this->putJson("/api/v1/projects/{$elsewhere->uuid}", ['name' => 'Hidden'])->assertOk();
        $this->deleteJson("/api/v1/tasks/{$uuid}")->assertOk();

        Sanctum::actingAs($this->member);
        $this->getJson("/api/v1/projects/{$this->project->uuid}/activity")->assertOk()
            ->assertJsonPath('data.*.description', [
                'Deleted task "Write brief".',
                'Moved task "Write brief" to in progress.',
                'Created task "Write brief".',
            ])
            ->assertJsonPath('data.0.actor_name', $this->owner->name)
            ->assertJsonMissingPath('data.0.ip_address');
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create(['timezone' => 'UTC']);
        $user->roles()->attach(Role::where('slug', $role->value)->value('id'));

        return $user;
    }

    private function join(User $user, ProjectMemberRole $role): void
    {
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function task(array $attributes = []): Task
    {
        return Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => 'todo',
            'due_date' => null,
            ...$attributes,
        ]);
    }
}
