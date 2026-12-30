<?php

namespace App\Http\Controllers\Api\V1\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TaskCommentResource;
use App\Models\Task;
use App\Models\User;
use App\Policies\TaskPolicy;
use App\Services\Notification\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class TaskCommentController extends Controller
{
    public function index(Request $request, Task $task): JsonResponse
    {
        $this->authorizeDiscussion($request->user(), $task);

        $comments = $task->comments()->with('author:id,name')->latest('id')->paginate(15);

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

        $validated = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $comment = $task->comments()->create([
            'user_id' => $actor->id,
            'body' => trim($validated['body']),
        ]);

        $task->load(['assignees', 'creator']);
        $recipients = $task->assignees->collect()
            ->push($task->creator)
            ->filter(fn (?User $recipient): bool => $recipient !== null
                && TaskPolicy::isWithinScope($recipient, $task)
                && Gate::forUser($recipient)->allows('view', $task));

        $notifications->notifyTask($task, 'task_commented', $actor, $recipients);

        return ApiResponse::success(
            data: new TaskCommentResource($comment->setRelation('author', $actor)),
            status: Response::HTTP_CREATED,
        );
    }

    private function authorizeDiscussion(User $actor, Task $task): void
    {
        abort_unless(TaskPolicy::isWithinScope($actor, $task), 404);
        Gate::authorize('view', $task);
    }
}
