<?php

namespace Tests\Feature\Tasks;

use App\Enums\ProjectMemberRole;
use App\Enums\UserRole;
use App\Jobs\SendTaskDiscussionEmail;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class TaskDiscussionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_comment_notifies_the_creator_and_eligible_assignees_once(): void
    {
        Notification::fake();
        Bus::fake([SendTaskDiscussionEmail::class]);
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        [$creator, $assignee, $author, $outsider] = User::factory()->count(4)->create()->all();
        $role = Role::where('slug', UserRole::Member->value)->firstOrFail();
        $project = Project::factory()->create(['owner_id' => $creator->id]);

        foreach ([$creator, $assignee, $author, $outsider] as $user) {
            $user->roles()->attach($role);
            $user->profile()->updateOrCreate([], ['notification_preferences' => ['email_notifications' => true]]);
            if ($user->id !== $outsider->id) {
                ProjectMember::factory()->create([
                    'project_id' => $project->id,
                    'user_id' => $user->id,
                    'role' => ProjectMemberRole::Member,
                ]);
            }
        }

        $task = Task::factory()->create(['project_id' => $project->id, 'creator_id' => $creator->id]);
        foreach ([$creator, $assignee, $author, $outsider] as $assigned) {
            TaskAssignment::factory()->create([
                'task_id' => $task->id,
                'user_id' => $assigned->id,
                'assigned_by' => $creator->id,
            ]);
        }

        Sanctum::actingAs($author);
        $url = "/api/v1/tasks/{$task->uuid}/comments";
        $this->postJson($url, ['body' => 'How is the draft coming along?'])
            ->assertCreated()
            ->assertJsonPath('data.author_name', $author->name);

        Sanctum::actingAs($assignee);
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.0.body', 'How is the draft coming along?')
            ->assertJsonPath('meta.total', 1);

        Notification::assertSentToTimes($creator, TaskNotification::class, 1);
        Notification::assertSentToTimes($assignee, TaskNotification::class, 1);
        Notification::assertNotSentTo($author, TaskNotification::class);
        Notification::assertNotSentTo($outsider, TaskNotification::class);
        Notification::assertSentTo($creator, TaskNotification::class, function (TaskNotification $notification) use ($creator, $task): bool {
            $payload = $notification->toArray($creator);

            return $payload['event'] === 'task_commented'
                && $payload['action_url'] === "/tasks?task={$task->uuid}"
                && ! str_contains($payload['message'], 'How is the draft coming along?');
        });
        $parent = $task->comments()->sole();
        $this->postJson($url, ['body' => 'The draft is ready.', 'parent_id' => $parent->id])
            ->assertCreated()
            ->assertJsonPath('data.reply_to.id', $parent->id)
            ->assertJsonPath('data.reply_to.author_name', $author->name);
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.0.reply_to.excerpt', $parent->body);

        Notification::assertSentTo($author, TaskNotification::class, function (TaskNotification $notification) use ($author): bool {
            return $notification->toArray($author)['event'] === 'task_comment_replied';
        });
        Bus::assertDispatchedTimes(SendTaskDiscussionEmail::class, 4);
        $reply = $task->comments()->where('parent_id', $parent->id)->sole();
        foreach ([[$parent, $creator], [$parent, $assignee], [$reply, $creator], [$reply, $author]] as [$comment, $recipient]) {
            Bus::assertDispatched(SendTaskDiscussionEmail::class, fn ($job) => $job->commentId === $comment->id
                && $job->recipientId === $recipient->id);
        }

        Notification::assertSentToTimes($creator, TaskNotification::class, 2);
        Notification::assertSentToTimes($assignee, TaskNotification::class, 1);
        Notification::assertNotSentTo($outsider, TaskNotification::class);
    }

    public function test_a_retry_reuses_the_same_resend_key_and_payload(): void
    {
        config(['services.resend.key' => 'test-key']);
        Http::fake(['https://api.resend.com/emails' => Http::sequence()
            ->push([], 429)
            ->push(['id' => 'accepted'], 200)]);
        $task = Task::factory()->create(['project_id' => null]);
        $recipient = $task->creator;
        $recipient->profile()->updateOrCreate([], ['notification_preferences' => ['email_notifications' => true]]);
        $comment = TaskComment::factory()->for($task)->create();
        $payload = [
            'from' => 'Hirgal <sender@example.test>',
            'to' => [$recipient->email],
            'subject' => 'New task comment',
            'text' => 'Open the task to read it.',
        ];
        $job = new SendTaskDiscussionEmail($comment->id, $recipient->id, $payload, now()->addHours(2));

        try {
            $job->handle();
            $this->fail('Expected rate limiting to trigger a retry.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('429', $exception->getMessage());
        }

        $job->handle();
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertTrue($request->hasHeader('Idempotency-Key', "hirgal-discussion/{$comment->id}/{$recipient->id}"));
            $this->assertSame($payload, $request->data());
        }
    }

    public function test_a_reply_cannot_reference_a_comment_on_another_task(): void
    {
        Notification::fake();
        $task = Task::factory()->create(['project_id' => null]);
        $otherComment = TaskComment::factory()->create();
        Sanctum::actingAs($task->creator);

        $this->postJson("/api/v1/tasks/{$task->uuid}/comments", [
            'body' => 'A reply',
            'parent_id' => $otherComment->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_id');

        $this->assertDatabaseCount('task_comments', 1);
        Notification::assertNothingSent();
    }

    public function test_users_outside_task_scope_cannot_read_or_post_comments(): void
    {
        Notification::fake();
        $task = Task::factory()->create(['project_id' => null]);
        TaskComment::factory()->for($task)->create(['user_id' => $task->creator_id]);
        Sanctum::actingAs(User::factory()->create());

        $url = "/api/v1/tasks/{$task->uuid}/comments";
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, ['body' => 'Out of scope'])->assertNotFound();

        $this->assertDatabaseCount('task_comments', 1);
        Notification::assertNothingSent();
    }

    public function test_empty_comments_cannot_be_posted(): void
    {
        $task = Task::factory()->create(['project_id' => null]);
        Sanctum::actingAs($task->creator);

        $this->postJson("/api/v1/tasks/{$task->uuid}/comments", ['body' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
        $this->assertDatabaseCount('task_comments', 0);
    }
}
