<?php

namespace Tests\Feature\Tasks;

use App\Actions\Tasks\CreateTaskAction;
use App\Enums\ProjectMemberRole;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $owner;

    protected User $lead;

    protected User $member;

    protected User $taskWorker;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);

        $pmRole = Role::where('slug', UserRole::ProjectManager->value)->first();
        $leadRole = Role::where('slug', UserRole::TeamLeader->value)->first();
        $memberRole = Role::where('slug', UserRole::Member->value)->first();

        $this->admin = User::factory()->create(['name' => 'Admin User']);
        $this->admin->roles()->attach(Role::where('slug', UserRole::SystemAdmin->value)->first()->id);

        $this->owner = User::factory()->create(['name' => 'Project Owner']);
        $this->owner->roles()->attach($pmRole->id);

        $this->lead = User::factory()->create(['name' => 'Contextual Lead']);
        $this->lead->roles()->attach($leadRole->id);

        $this->member = User::factory()->create(['name' => 'Contextual Member']);
        $this->member->roles()->attach($memberRole->id);

        $this->taskWorker = User::factory()->create(['name' => 'Task Worker']);
        $this->taskWorker->roles()->attach($leadRole->id);

        $this->project = Project::factory()->create(['owner_id' => $this->owner->id]);

        foreach ([
            [$this->owner, ProjectMemberRole::Owner],
            [$this->lead, ProjectMemberRole::Lead],
            [$this->member, ProjectMemberRole::Member],
            [$this->taskWorker, ProjectMemberRole::Member],
        ] as [$user, $role]) {
            ProjectMember::create([
                'project_id' => $this->project->id,
                'user_id' => $user->id,
                'role' => $role,
                'joined_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function auth(User $user, string $label = 'session'): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken($label)->plainTextToken];
    }

    public function test_task_cannot_be_reparented_to_itself_or_a_descendant(): void
    {
        $parent = Task::factory()->create(['project_id' => $this->project->id]);
        $child = Task::factory()->create(['project_id' => $this->project->id, 'parent_id' => $parent->id]);

        foreach ([$parent, $child] as $candidate) {
            $this->putJson('/api/v1/tasks/'.$parent->uuid, [
                'parent' => $candidate->uuid,
            ], $this->auth($this->owner))->assertUnprocessable()
                ->assertJsonValidationErrors('parent');
        }

        $this->assertNull($parent->fresh()->parent_id);
        $this->assertEquals($parent->id, $child->fresh()->parent_id);
    }

    public function test_member_can_list_only_scoped_tasks(): void
    {
        Task::factory()->create(['project_id' => $this->project->id, 'creator_id' => $this->owner->id]);

        $foreignProject = Project::factory()->create(['owner_id' => User::factory()->create()->id]);
        Task::factory()->create(['project_id' => $foreignProject->id]);

        $response = $this->getJson('/api/v1/tasks', $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);

        $this->assertSame(1, $response->json('meta.total'));
    }

    public function test_board_move_permission_matches_the_task_update_policy(): void
    {
        $task = Task::factory()->for($this->project)->create(['status' => TaskStatus::Todo]);
        $headers = $this->auth($this->taskWorker);

        $this->getJson('/api/v1/tasks?with_move_permissions=1', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.can_update', true);

        $this->putJson('/api/v1/tasks/'.$task->uuid, ['status' => TaskStatus::Done->value], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', TaskStatus::Done->value);
        $this->assertNotNull($task->fresh()->completed_at);

        ProjectMember::where('project_id', $this->project->id)->where('user_id', $this->taskWorker->id)
            ->update(['role' => ProjectMemberRole::Viewer]);

        $headers = $this->auth($this->taskWorker);
        $this->getJson('/api/v1/tasks?with_move_permissions=1', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.can_update', false);
        $this->putJson('/api/v1/tasks/'.$task->uuid, ['status' => TaskStatus::Todo->value], $headers)->assertForbidden();
    }

    public function test_task_search_matches_title_and_description_without_widening_project_scope(): void
    {
        $titleMatch = Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Release checklist']);
        $descriptionMatch = Task::factory()->create([
            'project_id' => $this->project->id,
            'title' => 'Deployment plan',
            'description' => 'Prepare the release',
        ]);
        Task::factory()->create(['project_id' => $this->project->id, 'title' => 'Unrelated task', 'description' => null]);
        Task::factory()->for(Project::factory(), 'project')->create(['title' => 'Release in another project']);

        $this->getJson('/api/v1/tasks?search=release&sort_by=title&sort_direction=asc', $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.uuid', $descriptionMatch->uuid)
            ->assertJsonPath('data.1.uuid', $titleMatch->uuid);
    }

    public function test_task_schedule_groups_and_counts_respect_project_scope_and_filters(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));

        $tasks = Task::factory()->for($this->project, 'project')->inProgress();
        $overdue = $tasks->create(['due_date' => today()->subDay()]);
        $tasks->create(['due_date' => today()]);
        $tasks->done()->create(['due_date' => today()]);
        $tasks->create(['due_date' => today()->addDay()]);
        $tasks->create(['due_date' => today()->addDays(2)]);
        $unscheduled = $tasks->create(['due_date' => null]);
        $closed = $tasks->done()->create(['due_date' => today()->subDay()]);
        Task::factory()->inProgress()->create(['due_date' => today()->subDay()]);

        $this->getJson('/api/v1/tasks?with_schedule=1', $this->auth($this->member))
            ->assertOk()
            ->assertJsonPath('meta.schedule', [
                'overdue' => 1,
                'today' => 2,
                'tomorrow' => 1,
                'upcoming' => 1,
                'other' => 2,
                'due_today' => 1,
                'due_tomorrow' => 1,
                'done_today' => 1,
            ]);

        $this->getJson('/api/v1/tasks?schedule=overdue', $this->auth($this->member))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $overdue->uuid);

        $this->getJson('/api/v1/tasks?schedule=other', $this->auth($this->member))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['uuid' => $unscheduled->uuid])
            ->assertJsonFragment(['uuid' => $closed->uuid]);

        $this->getJson('/api/v1/tasks?with_schedule=1&status=done', $this->auth($this->member))
            ->assertOk()
            ->assertJsonPath('meta.schedule.due_today', 0)
            ->assertJsonPath('meta.schedule.done_today', 1)
            ->assertJsonPath('meta.schedule.overdue', 0);
    }

    public function test_system_admin_can_list_all_tasks(): void
    {
        Task::factory()->create(['project_id' => $this->project->id, 'creator_id' => $this->owner->id]);
        $foreignProject = Project::factory()->create(['owner_id' => User::factory()->create()->id]);
        Task::factory()->create(['project_id' => $foreignProject->id]);

        $response = $this->getJson('/api/v1/tasks', $this->auth($this->admin, 'admin'))
            ->assertOk();

        $this->assertSame(2, $response->json('meta.total'));
    }

    public function test_member_without_tasks_create_can_create_but_cannot_update_delete_or_assign(): void
    {
        $headers = $this->auth($this->member);
        $path = '/api/v1/projects/'.$this->project->uuid.'/tasks';
        $task = $this->postJson($path, ['title' => 'Member task', 'assignees' => []], $headers)->assertCreated();
        $taskPath = '/api/v1/tasks/'.$task->json('data.uuid');

        $this->putJson($taskPath, ['status' => 'done'], $headers)->assertForbidden();
        $this->deleteJson($taskPath, [], $headers)->assertForbidden();
        $this->postJson($path, ['title' => 'Assigned task', 'assignees' => [$this->member->id]], $headers)->assertForbidden();
    }

    public function test_user_without_a_role_can_create_and_read_only_their_own_private_tasks(): void
    {
        $actor = User::factory()->create();
        $path = '/api/v1/tasks';
        $payload = ['title' => 'Private task', 'context' => 'other', 'assignees' => [], 'followers' => []];
        $this->postJson($path, $payload)->assertUnauthorized();
        $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', $payload, $this->auth($actor))->assertNotFound();
        $task = $this->postJson($path, $payload, $this->auth($actor))
            ->assertCreated()
            ->assertJsonPath('data.project', null);

        $taskPath = $path.'/'.$task->json('data.uuid');
        $foreignPrivateTask = Task::factory()->create(['project_id' => null, 'creator_id' => $this->member->id]);
        ProjectMember::factory()->create(['project_id' => $this->project->id, 'user_id' => $actor->id]);
        $projectTask = Task::factory()->create(['project_id' => $this->project->id, 'creator_id' => $actor->id]);

        $this->getJson($path, $this->auth($actor))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $task->json('data.uuid'));
        $this->getJson($taskPath, $this->auth($actor))->assertOk()->assertJsonPath('data.title', 'Private task');
        $this->getJson($path.'/'.$projectTask->uuid, $this->auth($actor))->assertForbidden();
        $this->getJson($path.'/'.$foreignPrivateTask->uuid, $this->auth($actor))->assertNotFound();
        $this->putJson($taskPath, ['status' => 'done'], $this->auth($actor))->assertForbidden();

        foreach ([$this->member, $this->admin] as $otherUser) {
            $this->getJson($path.'?search=Private%20task', $this->auth($otherUser))->assertOk()->assertJsonCount(0, 'data');
            $this->getJson($taskPath, $this->auth($otherUser))->assertNotFound();
        }
    }

    public function test_task_worker_with_global_permission_can_create_task(): void
    {
        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Ship the feature',
            'priority' => 'high',
            'status' => 'todo',
        ], $this->auth($this->taskWorker, 'worker'))
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Ship the feature')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.creator.id', $this->taskWorker->id);

        $this->assertDatabaseHas('tasks', [
            'uuid' => $response->json('data.uuid'),
            'project_id' => $this->project->id,
            'creator_id' => $this->taskWorker->id,
        ]);
    }

    public function test_create_task_requires_title(): void
    {
        $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [], $this->auth($this->lead, 'lead'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }

    public function test_creation_details_are_saved_and_only_one_reminder_is_delivered(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        $this->member->profile()->create(['department' => 'Engineering']);
        $tomorrow = today()->addDay()->toDateString();
        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Release checklist',
            'context' => 'department',
            'department' => 'Engineering',
            'description' => '<p onclick="alert(1)"><strong>Check</strong><img src=x onerror=alert(1)><script>alert(1)</script></p>',
            'description_is_rich_text' => true,
            'priority' => 'high',
            'status' => 'in_progress',
            'start_date' => today()->toDateString(),
            'due_date' => $tomorrow,
            'remind_on' => $tomorrow,
            'tags' => ['Release', 'QA'],
            'assignees' => [$this->member->id],
            'followers' => [$this->owner->id],
        ], $this->auth($this->taskWorker))
            ->assertCreated()
            ->assertJsonPath('data.context', 'department')
            ->assertJsonPath('data.department', 'Engineering')
            ->assertJsonPath('data.start_date', today()->toDateString())
            ->assertJsonPath('data.remind_on', $tomorrow)
            ->assertJsonPath('data.tags', ['Release', 'QA'])
            ->assertJsonPath('data.assignees.0.id', $this->member->id)
            ->assertJsonPath('data.followers.0.id', $this->owner->id);

        $uuid = $response->json('data.uuid');
        $this->getJson('/api/v1/tasks/'.$uuid, $this->auth($this->taskWorker))
            ->assertOk()
            ->assertJsonPath('data.description_html', '<p><strong>Check</strong></p>');

        $this->artisan('tasks:send-reminders')->assertSuccessful();
        $this->assertSame(0, $this->taskWorker->notifications()->count());
        $this->assertSame(1, $this->member->notifications()->count());

        $this->travel(1)->day();
        $this->artisan('tasks:send-reminders')->assertSuccessful();
        $this->artisan('tasks:send-reminders')->assertSuccessful();
        $this->assertSame(1, $this->taskWorker->notifications()->count());
        $this->getJson('/api/v1/notifications', $this->auth($this->taskWorker))
            ->assertOk()
            ->assertJsonPath('data.0.data.task_uuid', $uuid);
    }

    public function test_creation_rejects_invalid_timeline_and_out_of_context_people(): void
    {
        $this->member->profile()->create(['department' => 'Engineering']);
        $externalUser = User::factory()->create();
        $url = '/api/v1/projects/'.$this->project->uuid.'/tasks';

        $this->postJson($url, [
            'title' => 'Invalid dates',
            'start_date' => today()->toDateString(),
            'due_date' => today()->subDay()->toDateString(),
            'followers' => [$externalUser->id],
        ], $this->auth($this->taskWorker))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['due_date', 'followers.0']);

        $this->postJson($url, [
            'title' => 'Invalid roster',
            'context' => 'department',
            'department' => 'Engineering',
            'assignees' => [$this->owner->id],
        ], $this->auth($this->taskWorker))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignees');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_create_task_with_parent_from_same_project(): void
    {
        $parent = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Child task',
            'parent' => $parent->uuid,
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(201)
            ->assertJsonPath('data.parent.uuid', $parent->uuid);

        $this->assertDatabaseHas('tasks', [
            'uuid' => $response->json('data.uuid'),
            'parent_id' => $parent->id,
        ]);
    }

    public function test_create_task_with_foreign_parent_is_rejected(): void
    {
        $foreignProject = Project::factory()->create(['owner_id' => User::factory()->create()->id]);
        $foreignParent = Task::factory()->create(['project_id' => $foreignProject->id]);

        $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Cross-project child',
            'parent' => $foreignParent->uuid,
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }

    public function test_create_task_rejects_non_member_assignee(): void
    {
        $stranger = User::factory()->create();

        $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Assigned task',
            'assignees' => [$stranger->id],
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }

    public function test_create_task_with_project_member_assignee(): void
    {
        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Assigned task',
            'assignees' => [$this->member->id],
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(201);

        $assigneeIds = array_column($response->json('data.assignees'), 'id');
        $this->assertContains($this->member->id, $assigneeIds);
        $this->assertDatabaseHas('task_assignments', [
            'task_id' => $response->json('data.id'),
            'user_id' => $this->member->id,
            'assigned_by' => $this->lead->id,
        ]);
    }

    public function test_create_task_without_assignees(): void
    {
        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Unassigned task',
            'assignees' => [],
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(201);

        $this->assertSame([], $response->json('data.assignees'));
        $this->assertDatabaseMissing('task_assignments', [
            'task_id' => $response->json('data.id'),
        ]);
    }

    public function test_create_task_with_multiple_assignees(): void
    {
        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Multi-assigned task',
            'assignees' => [$this->member->id, $this->taskWorker->id],
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(201);

        $assigneeIds = array_column($response->json('data.assignees'), 'id');
        $this->assertContains($this->member->id, $assigneeIds);
        $this->assertContains($this->taskWorker->id, $assigneeIds);
        $this->assertCount(2, $assigneeIds);

        $taskId = $response->json('data.id');
        $this->assertDatabaseHas('task_assignments', [
            'task_id' => $taskId,
            'user_id' => $this->member->id,
            'assigned_by' => $this->lead->id,
        ]);
        $this->assertDatabaseHas('task_assignments', [
            'task_id' => $taskId,
            'user_id' => $this->taskWorker->id,
            'assigned_by' => $this->lead->id,
        ]);
    }

    public function test_create_task_rejects_duplicate_assignees(): void
    {
        $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Duplicate assignee task',
            'assignees' => [$this->member->id, $this->member->id],
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('assignees.1');
    }

    public function test_create_task_returns_assigned_user_directory_fields(): void
    {
        $response = $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Detailed assignee task',
            'assignees' => [$this->member->id],
        ], $this->auth($this->lead, 'lead'))
            ->assertStatus(201);

        $assignees = $response->json('data.assignees');
        $this->assertCount(1, $assignees);
        $first = $assignees[0];

        $this->assertSame($this->member->id, $first['id']);
        $this->assertSame($this->member->name, $first['name']);
        $this->assertSame($this->member->email, $first['email']);
        $this->assertArrayHasKey('avatar_url', $first);
        $this->assertArrayHasKey('timezone', $first);
        $this->assertArrayHasKey('job_title', $first);
        $this->assertArrayHasKey('department', $first);
    }

    public function test_create_task_rolls_back_if_assignment_persistence_fails(): void
    {
        $initialTaskCount = Task::count();
        $action = app(CreateTaskAction::class);

        TaskAssignment::creating(function (): never {
            throw new \RuntimeException('Simulated assignment persistence failure.');
        });

        try {
            $action->execute($this->lead, $this->project, [
                'title' => 'Rollback task',
                'assignees' => [$this->member->id],
            ]);
            $this->fail('Expected exception was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated assignment persistence failure.', $e->getMessage());
        } finally {
            TaskAssignment::flushEventListeners();
        }

        $this->assertSame($initialTaskCount, Task::count());
    }

    public function test_project_viewer_can_create_task(): void
    {
        ProjectMember::where('project_id', $this->project->id)
            ->where('user_id', $this->lead->id)
            ->update(['role' => ProjectMemberRole::Viewer]);

        $this->postJson('/api/v1/projects/'.$this->project->uuid.'/tasks', [
            'title' => 'Viewer task',
        ], $this->auth($this->lead, 'lead'))
            ->assertCreated();
    }

    public function test_foreign_project_filter_returns_404(): void
    {
        $foreignProject = Project::factory()->create(['owner_id' => User::factory()->create()->id]);

        $this->getJson('/api/v1/tasks?project='.$foreignProject->uuid, $this->auth($this->member, 'member'))
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'RESOURCE_NOT_FOUND');
    }

    public function test_invalid_project_filter_returns_422(): void
    {
        $this->getJson('/api/v1/tasks?project=not-a-uuid', $this->auth($this->member, 'member'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }

    public function test_task_show_out_of_scope_returns_404(): void
    {
        $foreignProject = Project::factory()->create(['owner_id' => User::factory()->create()->id]);
        $foreignTask = Task::factory()->create(['project_id' => $foreignProject->id]);

        $this->getJson('/api/v1/tasks/'.$foreignTask->uuid, $this->auth($this->member, 'member'))
            ->assertStatus(404);
    }

    public function test_task_show_returns_full_relations(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        $this->getJson('/api/v1/tasks/'.$task->uuid, $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonPath('data.uuid', $task->uuid)
            ->assertJsonPath('data.project.uuid', $this->project->uuid)
            ->assertJsonPath('data.creator.id', $this->owner->id);
    }

    public function test_update_task_to_done_sets_completed_at(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::InProgress,
            'completed_at' => null,
        ]);

        $response = $this->putJson('/api/v1/tasks/'.$task->uuid, ['status' => 'done'], $this->auth($this->lead, 'lead'))
            ->assertOk()
            ->assertJsonPath('data.status', 'done');

        $this->assertNotNull($response->json('data.completed_at'));
    }

    public function test_update_task_away_from_done_clears_completed_at(): void
    {
        $task = Task::factory()->done()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        $response = $this->putJson('/api/v1/tasks/'.$task->uuid, ['status' => 'todo'], $this->auth($this->lead, 'lead'))
            ->assertOk()
            ->assertJsonPath('data.status', 'todo');

        $this->assertNull($response->json('data.completed_at'));
    }

    public function test_viewer_contextual_role_cannot_update_task(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        ProjectMember::where('project_id', $this->project->id)
            ->where('user_id', $this->lead->id)
            ->update(['role' => ProjectMemberRole::Viewer]);

        $this->putJson('/api/v1/tasks/'.$task->uuid, ['title' => 'Nope'], $this->auth($this->lead, 'lead'))
            ->assertStatus(403);
    }

    public function test_task_worker_can_update_own_project_task(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        $this->putJson('/api/v1/tasks/'.$task->uuid, ['title' => 'Updated title'], $this->auth($this->taskWorker, 'worker'))
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated title');
    }

    public function test_delete_requires_tasks_delete_permission(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        $this->deleteJson('/api/v1/tasks/'.$task->uuid, [], $this->auth($this->lead, 'lead'))
            ->assertStatus(403);

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'deleted_at' => null]);
    }

    public function test_project_owner_can_delete_task(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
        ]);

        $this->deleteJson('/api/v1/tasks/'.$task->uuid, [], $this->auth($this->owner, 'owner'))
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
    }

    public function test_task_list_filters_by_status_priority_and_assignee(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'priority' => TaskPriority::Urgent,
        ]);
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Done,
            'priority' => TaskPriority::Low,
        ]);
        TaskAssignment::create([
            'task_id' => $task->id,
            'user_id' => $this->member->id,
            'assigned_by' => $this->owner->id,
            'assigned_at' => now(),
        ]);

        $this->getJson('/api/v1/tasks?status=todo&priority=urgent', $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $task->uuid);

        $this->getJson('/api/v1/tasks?assignee='.$this->member->id, $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $task->uuid);
    }

    public function test_unknown_task_uuid_returns_404(): void
    {
        $this->getJson('/api/v1/tasks/'.Str::uuid(), $this->auth($this->member, 'member'))
            ->assertStatus(404);
    }

    public function test_assigned_member_can_update_status_and_complete_task(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'priority' => TaskPriority::Medium,
        ]);

        TaskAssignment::create([
            'task_id' => $task->id,
            'user_id' => $this->member->id,
            'assigned_by' => $this->owner->id,
            'assigned_at' => now(),
        ]);

        // Member without global tasks.update can update their assigned task status
        $this->putJson('/api/v1/tasks/'.$task->uuid, [
            'status' => TaskStatus::InProgress->value,
        ], $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonPath('data.status', TaskStatus::InProgress->value);

        $this->assertNull($task->fresh()->completed_at);

        // Member can mark assigned task as done
        $this->putJson('/api/v1/tasks/'.$task->uuid, [
            'status' => TaskStatus::Done->value,
        ], $this->auth($this->member, 'member'))
            ->assertOk()
            ->assertJsonPath('data.status', TaskStatus::Done->value);

        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_followers_receive_notifications_on_status_change_and_completion(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'priority' => TaskPriority::High,
        ]);

        TaskAssignment::create([
            'task_id' => $task->id,
            'user_id' => $this->taskWorker->id,
            'assigned_by' => $this->owner->id,
            'assigned_at' => now(),
        ]);

        // Add member as follower
        $task->followers()->attach($this->member->id);

        // Worker updates status to in_progress
        $this->putJson('/api/v1/tasks/'.$task->uuid, [
            'status' => TaskStatus::InProgress->value,
        ], $this->auth($this->taskWorker, 'worker'))->assertOk();

        $statusNotification = $this->member->notifications()->latest('id')->first();
        $this->assertNotNull($statusNotification);
        $this->assertSame('task_status_changed', $statusNotification->data['event']);

        // Worker marks task as done
        $this->putJson('/api/v1/tasks/'.$task->uuid, [
            'status' => TaskStatus::Done->value,
        ], $this->auth($this->taskWorker, 'worker'))->assertOk();

        $notifications = $this->member->notifications()->get();
        $this->assertCount(2, $notifications);
        $doneNotification = $notifications->firstWhere('data.event', 'task_completed');
        $this->assertNotNull($doneNotification);
        $this->assertNotNull($doneNotification);
        $this->assertSame('task_completed', $doneNotification->data['event']);
    }

    public function test_update_task_syncs_followers_and_notifies_new_followers(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
        ]);

        $this->putJson('/api/v1/tasks/'.$task->uuid, [
            'followers' => [$this->member->id],
        ], $this->auth($this->lead, 'lead'))->assertOk();

        $this->assertDatabaseHas('task_followers', [
            'task_id' => $task->id,
            'user_id' => $this->member->id,
        ]);

        $followedNotification = $this->member->notifications()->latest('id')->first();
        $this->assertNotNull($followedNotification);
        $this->assertSame('task_followed', $followedNotification->data['event']);
    }

    public function test_task_assignment_supports_updating_followers(): void
    {
        $task = Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
        ]);

        $this->postJson('/api/v1/tasks/'.$task->uuid.'/assign', [
            'user_ids' => [$this->taskWorker->id],
            'followers' => [$this->member->id],
        ], $this->auth($this->owner, 'owner'))->assertOk();

        $this->assertDatabaseHas('task_assignments', [
            'task_id' => $task->id,
            'user_id' => $this->taskWorker->id,
        ]);

        $this->assertDatabaseHas('task_followers', [
            'task_id' => $task->id,
            'user_id' => $this->member->id,
        ]);
    }

    public function test_schedule_summary_consolidates_and_correctly_counts_all_schedule_buckets(): void
    {
        $today = CarbonImmutable::today($this->owner->timezone);
        $taskService = app(TaskService::class);

        // 1. Overdue task (open, due in past)
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::InProgress,
            'due_date' => $today->subDays(2)->toDateTimeString(),
        ]);

        // 2. Today tasks (one in progress, one done)
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::InProgress,
            'due_date' => $today->toDateTimeString(),
        ]);
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Done,
            'due_date' => $today->toDateTimeString(),
        ]);

        // 3. Tomorrow task (open)
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'due_date' => $today->addDay()->toDateTimeString(),
        ]);

        // 4. Upcoming task (open, due in 2 days)
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'due_date' => $today->addDays(2)->toDateTimeString(),
        ]);

        // 5. Other tasks (null due date, future due date, closed past task)
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'due_date' => null,
        ]);
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'due_date' => $today->addDays(5)->toDateTimeString(),
        ]);
        Task::factory()->create([
            'project_id' => $this->project->id,
            'creator_id' => $this->owner->id,
            'status' => TaskStatus::Done,
            'due_date' => $today->subDays(3)->toDateTimeString(),
        ]);

        $summary = $taskService->scheduleSummary($this->owner, []);

        $this->assertSame(1, $summary['overdue']);
        $this->assertSame(2, $summary['today']);
        $this->assertSame(1, $summary['tomorrow']);
        $this->assertSame(1, $summary['upcoming']);
        $this->assertSame(3, $summary['other']);
        $this->assertSame(1, $summary['due_today']);
        $this->assertSame(1, $summary['due_tomorrow']);
        $this->assertSame(1, $summary['done_today']);

        // Verify API endpoint with_schedule=1 returns the consolidated summary
        $response = $this->getJson('/api/v1/tasks?with_schedule=1', $this->auth($this->owner))->assertOk();
        $response->assertJsonPath('meta.schedule.overdue', 1)
            ->assertJsonPath('meta.schedule.today', 2)
            ->assertJsonPath('meta.schedule.tomorrow', 1)
            ->assertJsonPath('meta.schedule.upcoming', 1)
            ->assertJsonPath('meta.schedule.other', 3)
            ->assertJsonPath('meta.schedule.due_today', 1)
            ->assertJsonPath('meta.schedule.due_tomorrow', 1)
            ->assertJsonPath('meta.schedule.done_today', 1);
    }
}
