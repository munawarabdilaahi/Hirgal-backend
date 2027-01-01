<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ActivityLogService
{
    private const PROJECT_ACTIONS = ['project.created', 'project.updated', 'project.deleted'];

    private const TASK_ACTIONS = ['task.created', 'task.updated', 'task.deleted'];

    /**
     * System-wide audit timeline for actors holding the audit.view ability.
     *
     * @param  array<string, mixed>  $filters
     */
    public function systemList(array $filters): LengthAwarePaginator
    {
        $query = ActivityLog::query()->with('user:id,name');

        $this->applyFilters($query, $filters);

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();
    }

    /**
     * Personal events and lifecycle activity for resources the member can currently access.
     *
     * @param  array<string, mixed>  $filters
     */
    public function ownTimeline(User $user, array $filters): LengthAwarePaginator
    {
        $query = ActivityLog::query()->with('user:id,name');

        if ($user->isSystemAdmin()) {
            $query->where('user_id', $user->id);
        } else {
            $query->where(function (Builder $visible) use ($user): void {
                $visible->where(fn (Builder $personal) => $personal
                    ->where('user_id', $user->id)
                    ->whereNotIn('action', [...self::PROJECT_ACTIONS, ...self::TASK_ACTIONS]));

                if ($user->hasPermission('projects.view')) {
                    $visible->orWhere(fn (Builder $logs) => $logs
                        ->where('subject_type', Project::class)
                        ->whereIn('action', self::PROJECT_ACTIONS)
                        ->whereIn('subject_id', Project::query()->forParticipant($user)->select('id')));
                }

                $tasks = Task::query()->where(function (Builder $accessibleTasks) use ($user): void {
                    $accessibleTasks->where(fn (Builder $personalTasks) => $personalTasks
                        ->whereNull('project_id')
                        ->where('creator_id', $user->id));

                    if ($user->hasPermission('tasks.view')) {
                        $accessibleTasks->orWhereHas('project', fn (Builder $projects) => $projects->forParticipant($user));
                    }
                });

                $visible->orWhere(fn (Builder $logs) => $logs
                    ->where('subject_type', Task::class)
                    ->whereIn('action', self::TASK_ACTIONS)
                    ->whereIn('subject_id', $tasks->select('id')));
            });
        }

        $this->applyFilters($query, $filters);

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();
    }

    /**
     * @param  Builder<ActivityLog>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<ActivityLog>
     */
    private function applyFilters($query, array $filters)
    {
        if (isset($filters['action'])) {
            $query->where('action', $filters['action']);
        }
        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (isset($filters['subject_type'])) {
            $query->where('subject_type', $filters['subject_type']);
        }
        if (isset($filters['subject_id'])) {
            $query->where('subject_id', $filters['subject_id']);
        }
        if (isset($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return $query;
    }
}
