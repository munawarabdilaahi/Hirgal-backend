<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        // 22:00 UTC on Wednesday 13 January is already Thursday 14 January in Nairobi.
        $this->travelTo('2027-01-13 22:00:00');

        $this->actor = User::factory()->create(['timezone' => 'Africa/Nairobi']);
        $this->actor->roles()->attach(Role::where('slug', UserRole::ProjectManager->value)->value('id'));
        $this->project = Project::factory()->create(['owner_id' => $this->actor->id, 'status' => ProjectStatus::Active]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function assignedTask(array $attributes, ?User $assignee = null): Task
    {
        $task = Task::factory()->create(['project_id' => $this->project->id, 'due_date' => null, 'status' => TaskStatus::Todo, ...$attributes]);
        $task->assignees()->attach($assignee ?? $this->actor, ['assigned_by' => $this->actor->id]);

        return $task;
    }

    public function test_summary_counts_assigned_tasks_by_the_date_in_the_account_time_zone(): void
    {
        $this->assignedTask(['due_date' => '2027-01-14']);
        $this->assignedTask(['due_date' => '2027-01-13', 'status' => TaskStatus::InReview]);
        $this->assignedTask(['due_date' => '2026-12-20']);
        $this->assignedTask(['due_date' => '2026-11-01']);
        $this->assignedTask(['due_date' => '2027-01-17']);
        $this->assignedTask(['due_date' => '2027-01-10', 'status' => TaskStatus::Cancelled]);
        $this->assignedTask(['due_date' => '2027-01-14'], User::factory()->create());

        $this->actingAs($this->actor, 'sanctum')->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonPath('data.today', '2027-01-14')
            ->assertJsonPath('data.active_projects', 1)
            ->assertJsonPath('data.tasks.by_status', ['backlog' => 0, 'todo' => 4, 'in_progress' => 0, 'in_review' => 1, 'done' => 0, 'cancelled' => 1])
            ->assertJsonPath('data.tasks.due_today', 1)
            ->assertJsonPath('data.tasks.overdue', 3)
            ->assertJsonPath('data.tasks.overdue_by_age', ['week' => 1, 'month' => 1, 'older' => 1])
            ->assertJsonPath('data.tasks.deadlines.0', ['date' => '2027-01-11', 'count' => 0])
            ->assertJsonPath('data.tasks.deadlines.2', ['date' => '2027-01-13', 'count' => 1])
            ->assertJsonPath('data.tasks.deadlines.6', ['date' => '2027-01-17', 'count' => 1]);
    }

    public function test_weekly_progress_places_finished_tasks_in_local_monday_weeks(): void
    {
        // Sunday 22:00 UTC is Monday 01:00 in Nairobi, so it belongs to the current week.
        $this->assignedTask(['status' => TaskStatus::Done, 'completed_at' => '2027-01-10 22:00:00']);
        $this->assignedTask(['status' => TaskStatus::Done, 'completed_at' => '2027-01-10 20:00:00']);
        $this->assignedTask(['status' => TaskStatus::Done, 'completed_at' => '2026-10-01 08:00:00']);

        $weeks = $this->actingAs($this->actor, 'sanctum')->getJson('/api/v1/dashboard/summary')
            ->assertOk()->assertJsonCount(8, 'data.tasks.weekly_completed')->json('data.tasks.weekly_completed');

        $this->assertSame(['week_start' => '2026-11-23', 'count' => 0], $weeks[0]);
        $this->assertSame(['week_start' => '2027-01-04', 'count' => 1], $weeks[6]);
        $this->assertSame(['week_start' => '2027-01-11', 'count' => 1], $weeks[7]);
    }

    public function test_tasks_needing_action_are_ordered_by_due_date_and_leave_out_undated_backlog(): void
    {
        $undated = $this->assignedTask([]);
        $dueBacklog = $this->assignedTask(['status' => TaskStatus::Backlog, 'due_date' => '2027-01-14']);
        $late = $this->assignedTask(['due_date' => '2027-01-02']);
        $this->assignedTask(['status' => TaskStatus::Backlog]);
        $this->assignedTask(['status' => TaskStatus::Done, 'due_date' => '2027-01-01']);

        $response = $this->actingAs($this->actor, 'sanctum')->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonPath('data.tasks.needs_action.0.due_date', '2027-01-02')
            ->assertJsonPath('data.tasks.needs_action.0.project', $this->project->name);

        $this->assertSame([$late->uuid, $dueBacklog->uuid, $undated->uuid], $response->json('data.tasks.needs_action.*.uuid'));
    }

    public function test_sections_are_empty_without_permission_and_guests_are_refused(): void
    {
        $this->getJson('/api/v1/dashboard/summary')->assertUnauthorized();

        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonPath('data.active_projects', null)
            ->assertJsonPath('data.tasks', null);
    }
}
