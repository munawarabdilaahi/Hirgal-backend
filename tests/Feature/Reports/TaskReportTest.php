<?php

namespace Tests\Feature\Reports;

use App\Enums\ProjectMemberRole;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskReportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        $this->travelTo('2027-01-13 12:00:00');

        $this->manager = $this->userWithRole(UserRole::ProjectManager, ['name' => 'Amina', 'timezone' => 'Africa/Nairobi']);
        $this->project = Project::factory()->create(['owner_id' => $this->manager->id, 'name' => 'Atlas']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function userWithRole(UserRole $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->attach(Role::where('slug', $role->value)->value('id'));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, User>  $assignees
     */
    private function task(array $attributes = [], array $assignees = []): Task
    {
        $task = Task::factory()->create(['project_id' => $this->project->id, 'status' => TaskStatus::Todo, 'due_date' => '2027-02-01', ...$attributes]);
        foreach ($assignees as $assignee) {
            $task->assignees()->attach($assignee, ['assigned_by' => $this->manager->id]);
        }

        return $task;
    }

    /**
     * @return array<string, int|string|null>
     */
    private function counts(?string $id, string $name, int $total, int $done, int $open, int $overdue, int $cancelled, ?int $completion): array
    {
        return compact('id', 'name', 'total', 'done', 'open', 'overdue', 'cancelled', 'completion');
    }

    public function test_project_results_match_the_project_page_the_task_list_and_the_dashboard(): void
    {
        $this->task(['status' => TaskStatus::Done, 'due_date' => '2027-01-01'], [$this->manager]);
        $this->task(['due_date' => '2027-01-12'], [$this->manager]);
        $this->task([], [$this->manager]);
        $this->task(['status' => TaskStatus::Cancelled, 'due_date' => '2027-01-01'], [$this->manager]);
        Task::factory()->create();
        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/v1/reports/tasks?group=project')->assertOk()
            ->assertJsonPath('data.rows', [$this->counts($this->project->uuid, 'Atlas', 4, 1, 2, 1, 1, 33)])
            ->assertJsonPath('data.totals', $this->counts(null, 'All tasks', 4, 1, 2, 1, 1, 33));

        $this->getJson('/api/v1/projects/'.$this->project->uuid)->assertOk()
            ->assertJsonPath('data.progress', ['done' => 1, 'open' => 2, 'overdue' => 1]);
        $this->getJson('/api/v1/tasks?with_schedule=1')->assertOk()
            ->assertJsonPath('meta.total', 4)->assertJsonPath('meta.schedule.overdue', 1);
        $this->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonPath('data.tasks.overdue', 1)->assertJsonPath('data.tasks.by_status.done', 1);
    }

    public function test_a_shared_task_counts_for_each_person_and_team_but_once_in_the_totals(): void
    {
        $colleague = User::factory()->create(['name' => 'Bashir']);
        $formerColleague = User::factory()->create(['name' => 'Zeinab']);
        $this->task([], [$this->manager, $colleague, $formerColleague]);
        $this->task();
        $formerColleague->delete();
        $teams = collect(['Design', 'Platform'])->map(fn (string $name): Team => Team::factory()->create(['name' => $name]));
        $teams->each(fn (Team $team) => $team->projects()->attach($this->project));
        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/v1/reports/tasks?group=person')->assertOk()
            ->assertJsonPath('data.rows', [
                $this->counts((string) $this->manager->id, 'Amina', 1, 0, 1, 0, 0, 0),
                $this->counts((string) $colleague->id, 'Bashir', 1, 0, 1, 0, 0, 0),
                $this->counts(null, 'Not assigned', 1, 0, 1, 0, 0, 0),
            ])->assertJsonPath('data.totals.total', 2);

        $this->getJson('/api/v1/reports/tasks?group=team')->assertOk()
            ->assertJsonPath('data.rows', [
                $this->counts($teams[0]->uuid, 'Design', 2, 0, 2, 0, 0, 0),
                $this->counts($teams[1]->uuid, 'Platform', 2, 0, 2, 0, 0, 0),
            ])->assertJsonPath('data.totals.total', 2);
    }

    public function test_dates_include_both_ends_and_follow_the_account_time_zone(): void
    {
        $this->task(['due_date' => '2027-01-10']);
        $this->task(['due_date' => '2027-01-12']);
        $this->task(['due_date' => '2027-01-13']);
        $this->task(['due_date' => null]);
        // 22:00 UTC on 9 January is 01:00 on 10 January in Nairobi.
        $this->task(['status' => TaskStatus::Done, 'due_date' => null, 'completed_at' => '2027-01-09 22:00:00']);
        $this->task(['status' => TaskStatus::Done, 'due_date' => null, 'completed_at' => '2027-01-12 22:00:00']);
        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/v1/reports/tasks?group=project&from=2027-01-10&to=2027-01-12')->assertOk()
            ->assertJsonPath('data.totals.total', 2);
        $this->getJson('/api/v1/reports/tasks?group=project&date_by=completed&from=2027-01-10&to=2027-01-12')->assertOk()
            ->assertJsonPath('data.totals', $this->counts(null, 'All tasks', 1, 1, 0, 0, 0, 100));
        $this->getJson('/api/v1/reports/tasks?group=project&from=2030-01-01')->assertOk()
            ->assertJsonPath('data.rows', [])
            ->assertJsonPath('data.totals', $this->counts(null, 'All tasks', 0, 0, 0, 0, 0, null));
    }

    public function test_members_only_see_results_from_their_own_projects(): void
    {
        $member = $this->userWithRole(UserRole::Member);
        $this->task();
        $shared = Project::factory()->create(['name' => 'Shared']);
        ProjectMember::create(['project_id' => $shared->id, 'user_id' => $member->id, 'role' => ProjectMemberRole::Member, 'joined_at' => now()]);
        $this->task(['project_id' => $shared->id]);
        $this->task(['project_id' => null, 'creator_id' => $member->id]);
        $this->task(['project_id' => null, 'creator_id' => $this->manager->id]);

        $response = $this->actingAs($member, 'sanctum')->getJson('/api/v1/reports/tasks?group=project')->assertOk()
            ->assertJsonPath('data.totals.total', 2);

        $this->assertSame(['Shared', 'Personal tasks'], $response->json('data.rows.*.name'));
    }

    public function test_reports_require_task_access_and_valid_filters(): void
    {
        $this->getJson('/api/v1/reports/tasks?group=project')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/reports/tasks?group=project')->assertForbidden();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/reports/tasks/export?group=project')->assertForbidden();

        $this->actingAs($this->userWithRole(UserRole::Member), 'sanctum')->getJson('/api/v1/reports/tasks?group=team')
            ->assertUnprocessable()->assertJsonValidationErrors('group');
        $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/reports/tasks?group=project&from=2027-01-12&to=2027-01-10')
            ->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_csv_contains_the_same_numbers_and_never_a_formula(): void
    {
        $this->project->update(['name' => '=HYPERLINK("http://example.test")']);
        $this->task(['status' => TaskStatus::Done]);
        $this->task(['due_date' => '2027-01-01']);

        $csv = $this->actingAs($this->manager, 'sanctum')->get('/api/v1/reports/tasks/export?group=project')
            ->assertOk()->assertDownload('tasks-by-project.csv')->streamedContent();

        $this->assertSame("\u{FEFF}".implode("\n", [
            'Project,"Total tasks",Done,Open,Overdue,Cancelled,"Completed %"',
            '"\'=HYPERLINK(""http://example.test"")",2,1,1,1,0,50',
            '"All tasks",2,1,1,1,0,50',
            '',
        ]), $csv);
    }
}
