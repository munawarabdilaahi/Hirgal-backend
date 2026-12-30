<?php

namespace App\Http\Controllers\Api\V1\Tasks;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TaskCommentResource;
use App\Jobs\SendTaskDiscussionEmail;
use App\Models\Task;
use App\Models\User;
use App\Policies\TaskPolicy;
use App\Services\Notification\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class TaskCommentController extends Controller
{
    public function index(Request $request, Task $task): JsonResponse
    {
        $this->authorizeDiscussion($request->user(), $task);

        $comments = $task->comments()
            ->with(['author:id,name', 'parent' => fn ($query) => $query->where('task_id', $task->id)->with('author:id,name')])
            ->latest('id')
            ->paginate(15);

        return ApiResponse::success(
            data: TaskCommentResource::collection($comments->items()),
            meta: [
                'current_page' => $comments->currentPage(),
                'last_page' => $comments->lastPage(),
                'per_page' => $comments->perPage(),
                'total' => $comments->total(),
            ],
        );
    }

    public function store(Request $request, Task $task, NotificationService $notifications): JsonResponse
    {
        $actor = $request->user();
        $this->authorizeDiscussion($actor, $task);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'parent_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        $parent = null;
        if (isset($validated['parent_id'])) {
            $parent = $task->comments()->with('author')->find($validated['parent_id']);
            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => 'This comment is no longer available in the discussion.']);
            }
        }

        $comment = $task->comments()->create([
            'user_id' => $actor->id,
            'body' => trim($validated['body']),
            'parent_id' => $parent?->id,
        ]);

        $task->load(['assignees', 'creator']);
        $recipients = $task->assignees->collect()
            ->push($task->creator, $parent?->author)
            ->filter(fn (?User $recipient): bool => $recipient !== null
                && TaskPolicy::isWithinScope($recipient, $task)
                && Gate::forUser($recipient)->allows('view', $task));

        $notifications->notifyTask($task, $parent ? 'task_comment_replied' : 'task_commented', $actor, $recipients);

        $subject = $parent ? 'New task discussion reply' : 'New task comment';
        $url = rtrim(config('app.frontend_url', config('app.url')), '/')."/tasks?task={$task->uuid}";
        $from = config('mail.from.name').' <'.config('mail.from.address').'>';

        foreach ($recipients->unique('id') as $recipient) {
            if ($recipient->id === $actor->id || $recipient->account_status !== AccountStatus::Active
                || ! $recipient->wantsTaskDiscussionEmail()) {
                continue;
            }

            SendTaskDiscussionEmail::dispatch($comment->id, $recipient->id, [
                'from' => $from,
                'to' => [$recipient->email],
                'subject' => $subject,
                'text' => "$subject on Hirgal. Open the task to read it:\n$url",
            ], now()->addHours(2))->afterCommit();
        }

        return ApiResponse::success(
            data: new TaskCommentResource($comment->setRelation('author', $actor)->setRelation('parent', $parent)),
            status: Response::HTTP_CREATED,
        );
    }

    private function authorizeDiscussion(User $actor, Task $task): void
    {
        abort_unless(TaskPolicy::isWithinScope($actor, $task), 404);
        Gate::authorize('view', $task);
    }
}
