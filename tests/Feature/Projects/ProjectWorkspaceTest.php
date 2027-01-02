<?php

namespace Tests\Feature\Projects;

use App\Enums\ProjectMemberRole;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $outsider;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        Storage::fake('local');

        $this->owner = $this->userWithRole(UserRole::ProjectManager);
        $this->member = $this->userWithRole(UserRole::Member);
        $this->outsider = $this->userWithRole(UserRole::ProjectManager);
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

    public function test_owner_manages_milestones_and_links_tasks(): void
    {
        Sanctum::actingAs($this->owner);
        $url = "/api/v1/projects/{$this->project->uuid}/milestones";

        $uuid = $this->postJson($url, ['title' => 'Beta launch', 'due_date' => '2027-02-01'])
            ->assertCreated()->assertJsonPath('data.completed_at', null)->json('data.uuid');
        $this->postJson($url, ['title' => 'Kick-off', 'due_date' => '2027-01-05'])->assertCreated();
        $task = $this->task(['status' => 'done']);
        $this->putJson("/api/v1/tasks/{$task->uuid}", ['milestone' => $uuid])
            ->assertOk()->assertJsonPath('data.milestone.title', 'Beta launch');
        $this->task();

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.*.title', ['Kick-off', 'Beta launch'])
            ->assertJsonPath('data.1.progress', ['done' => 1, 'open' => 0, 'overdue' => 0]);
        $this->getJson("/api/v1/tasks?milestone={$uuid}")->assertOk()->assertJsonPath('data.*.uuid', [$task->uuid]);

        $this->putJson("{$url}/{$uuid}", ['completed' => true])->assertOk();
        $this->assertNotNull(ProjectMilestone::where('uuid', $uuid)->value('completed_at'));

        $this->deleteJson("{$url}/{$uuid}")->assertOk();
        $this->assertNull($task->fresh()->milestone_id);
    }

    public function test_milestones_require_a_title_and_a_real_date(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson("/api/v1/projects/{$this->project->uuid}/milestones", ['due_date' => '2027-02-30'])
            ->assertUnprocessable()->assertJsonValidationErrors(['title', 'due_date']);
    }

    public function test_members_can_view_but_not_change_milestones(): void
    {
        $milestone = ProjectMilestone::factory()->create(['project_id' => $this->project->id]);
        $url = "/api/v1/projects/{$this->project->uuid}/milestones";
        Sanctum::actingAs($this->member);

        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($url, ['title' => 'Mine', 'due_date' => '2027-01-05'])->assertForbidden();
        $this->putJson("{$url}/{$milestone->uuid}", ['title' => 'Mine'])->assertForbidden();
        $this->deleteJson("{$url}/{$milestone->uuid}")->assertForbidden();
    }

    public function test_milestones_of_another_project_cannot_be_used(): void
    {
        $foreign = ProjectMilestone::factory()->create();
        $task = $this->task();
        Sanctum::actingAs($this->owner);

        $this->putJson("/api/v1/projects/{$this->project->uuid}/milestones/{$foreign->uuid}", ['title' => 'Taken'])->assertNotFound();
        $this->putJson("/api/v1/tasks/{$task->uuid}", ['milestone' => $foreign->uuid])
            ->assertUnprocessable()->assertJsonValidationErrors('milestone');
        $this->postJson("/api/v1/projects/{$this->project->uuid}/tasks", ['title' => 'New', 'milestone' => $foreign->uuid])
            ->assertUnprocessable()->assertJsonValidationErrors('milestone');
    }

    public function test_people_outside_the_project_cannot_reach_its_workspace(): void
    {
        $milestone = ProjectMilestone::factory()->create(['project_id' => $this->project->id]);
        $attachment = $this->attachment($this->owner);
        Sanctum::actingAs($this->outsider);
        $project = "/api/v1/projects/{$this->project->uuid}";
        $files = "/api/v1/tasks/{$attachment->task->uuid}/attachments";

        foreach (["{$project}/milestones", "{$project}/files", "{$project}/activity", $files, "{$files}/{$attachment->id}"] as $url) {
            $this->getJson($url)->assertNotFound();
        }
        $this->postJson("{$project}/milestones", ['title' => 'Mine', 'due_date' => '2027-01-05'])->assertNotFound();
        $this->deleteJson("{$project}/milestones/{$milestone->uuid}")->assertNotFound();
        $this->postJson($files, ['file' => UploadedFile::fake()->create('brief.pdf', 10)])->assertNotFound();
        $this->deleteJson("{$files}/{$attachment->id}")->assertNotFound();
        Storage::disk('local')->assertExists($attachment->file_path);
    }

    public function test_task_files_are_stored_privately_and_downloaded_with_their_original_name(): void
    {
        $task = $this->task();
        $task->assignees()->attach($this->member, ['assigned_by' => $this->owner->id]);
        Sanctum::actingAs($this->member);
        $url = "/api/v1/tasks/{$task->uuid}/attachments";

        $response = $this->postJson($url, ['file' => UploadedFile::fake()->createWithContent('Budget 2027.csv', 'a,b')])
            ->assertCreated()->assertJsonPath('data.file_name', 'Budget 2027.csv')->assertJsonMissingPath('data.file_path');
        $attachment = TaskAttachment::sole();
        Storage::disk('local')->assertExists($attachment->file_path);

        $download = $this->get("{$url}/{$attachment->id}")->assertOk()->assertDownload('Budget 2027.csv')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('a,b', $download->streamedContent());
        $this->getJson("/api/v1/projects/{$this->project->uuid}/files")->assertOk()
            ->assertJsonPath('data.0.id', $response->json('data.id'))->assertJsonPath('data.0.task.uuid', $task->uuid);

        $this->deleteJson("{$url}/{$attachment->id}")->assertOk();
        Storage::disk('local')->assertMissing($attachment->file_path);
        $this->assertModelMissing($attachment);
    }

    public function test_upload_retries_reuse_only_identical_recent_files_on_the_same_task(): void
    {
        Sanctum::actingAs($this->owner);
        $url = "/api/v1/tasks/{$this->task()->uuid}/attachments";
        $upload = fn (string $body) => $this->postJson($url, [
            'file' => UploadedFile::fake()->createWithContent('report.txt', $body),
        ])->assertCreated()->json('data.id');

        $first = $upload('one');
        $this->travel(11)->seconds();
        $this->assertSame($first, $upload('one'));
        $this->assertDatabaseCount('task_attachments', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertNotSame($first, $upload('two'));
        $this->travel(61)->seconds();
        $this->assertNotSame($first, $upload('one'));
    }

    public function test_files_over_ten_megabytes_or_of_unsafe_types_are_rejected(): void
    {
        $url = "/api/v1/tasks/{$this->task()->uuid}/attachments";
        Sanctum::actingAs($this->owner);

        foreach ([UploadedFile::fake()->create('large.pdf', 10241), UploadedFile::fake()->createWithContent('page.html', '<script>1</script>')] as $file) {
            $this->postJson($url, ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->postJson($url, ['file' => UploadedFile::fake()->create('limit.pdf', 10240)])->assertCreated();
        $this->assertDatabaseCount('task_attachments', 1);
    }

    public function test_members_cannot_upload_to_tasks_they_cannot_update_or_delete_other_peoples_files(): void
    {
        $attachment = $this->attachment($this->owner);
        $url = "/api/v1/tasks/{$attachment->task->uuid}/attachments";
        Sanctum::actingAs($this->member);

        $this->getJson($url)->assertOk()->assertJsonPath('data.0.can_delete', false);
        $this->postJson($url, ['file' => UploadedFile::fake()->create('brief.pdf', 10)])->assertForbidden();
        $this->deleteJson("{$url}/{$attachment->id}")->assertForbidden();

        $other = $this->task();
        $this->getJson("/api/v1/tasks/{$other->uuid}/attachments/{$attachment->id}")->assertNotFound();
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

    public function test_project_activity_hides_task_entries_from_people_who_may_not_view_tasks(): void
    {
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/projects/{$this->project->uuid}/tasks", ['title' => 'Private brief'])->assertCreated();
        $this->postJson("/api/v1/projects/{$this->project->uuid}/milestones", ['title' => 'Beta', 'due_date' => '2027-01-05'])->assertCreated();
        Role::where('slug', UserRole::Member->value)->sole()->permissions()->detach(Permission::where('slug', 'tasks.view')->value('id'));

        Sanctum::actingAs($this->member->fresh());
        $this->getJson("/api/v1/projects/{$this->project->uuid}/activity")->assertOk()
            ->assertJsonPath('data.*.description', ['Added milestone "Beta".']);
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

    private function attachment(User $uploader): TaskAttachment
    {
        $attachment = TaskAttachment::factory()->create(['task_id' => $this->task()->id, 'user_id' => $uploader->id]);
        Storage::disk('local')->put($attachment->file_path, 'contents');

        return $attachment;
    }
}
