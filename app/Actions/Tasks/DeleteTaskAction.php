<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;

class DeleteTaskAction
{
    /**
     * Soft-delete the task so it can be recovered from trash semantics.
     */
    public function execute(Task $task, ?User $actor = null): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $task->delete();

            if ($task->project !== null) {
                app(ActivityLogger::class)->recordForProject($task->project, 'task.deleted', $task, "Deleted task \"{$task->title}\".", $actor);
            }

            return $task;
        });
    }
}
