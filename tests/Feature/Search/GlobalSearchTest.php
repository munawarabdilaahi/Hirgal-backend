<?php

namespace Tests\Feature\Search;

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
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
    }

    public function test_search_finds_only_tasks_projects_and_people_the_member_may_open(): void
    {
        $member = User::factory()->create(['name' => 'Member']);
        $member->roles()->attach(Role::where('slug', UserRole::Member->value)->value('id'));
        $person = User::factory()->create(['name' => 'Atlas Omar']);
        $project = Project::factory()->create(['name' => 'Atlas rollout']);
        ProjectMember::create(['project_id' => $project->id, 'user_id' => $member->id, 'role' => ProjectMemberRole::Member, 'joined_at' => now()]);
        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Prepare atlas launch']);
        $personal = Task::factory()->create(['project_id' => null, 'creator_id' => $member->id, 'title' => 'My atlas notes']);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Unrelated']);
        $hidden = Project::factory()->create(['name' => 'Atlas secret']);
        Task::factory()->create(['project_id' => $hidden->id, 'title' => 'Secret atlas task']);
        Task::factory()->create(['project_id' => null, 'creator_id' => $person->id, 'title' => 'Private atlas task']);

        $response = $this->actingAs($member, 'sanctum')->getJson('/api/v1/search?q=atlas')->assertOk()
            ->assertJsonPath('data.projects', [['uuid' => $project->uuid, 'name' => 'Atlas rollout', 'status' => $project->status->value]]);

        $this->assertEqualsCanonicalizing([$task->uuid, $personal->uuid], $response->json('data.tasks.*.uuid'));
        $this->assertSame([$person->id], $response->json('data.people.*.id'));
    }

    public function test_accounts_without_permissions_only_find_their_personal_tasks(): void
    {
        $actor = User::factory()->create(['name' => 'Atlas user']);
        Project::factory()->create(['owner_id' => $actor->id, 'name' => 'Atlas rollout']);
        $personal = Task::factory()->create(['project_id' => null, 'creator_id' => $actor->id, 'title' => 'Atlas notes']);

        $this->actingAs($actor, 'sanctum')->getJson('/api/v1/search?q=atlas')->assertOk()
            ->assertJsonPath('data.projects', [])
            ->assertJsonPath('data.people', [])
            ->assertJsonCount(1, 'data.tasks')
            ->assertJsonPath('data.tasks.0.uuid', $personal->uuid);
    }

    public function test_search_requires_a_signed_in_user_and_two_characters(): void
    {
        $this->getJson('/api/v1/search?q=atlas')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/search?q=a')
            ->assertUnprocessable()->assertJsonValidationErrors('q');
    }
}
