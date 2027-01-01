<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ActivityLogService
{
    public const PROJECT_ACTIONS = ['project.created', 'project.updated', 'project.status_changed', 'project.deleted'];

    public const TASK_ACTIONS = ['task.created', 'task.updated', 'task.status_changed', 'task.deleted'];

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
                    ->whereNotIn('action', [...self::PROJECT_ACTIONS, ...self::TASK_ACTIONS, ...array_merge(...array_values(SharedActivityScope::ACTIONS))]));

                foreach (SharedActivityScope::ACTIONS as $type => $actions) {
                    if (! $user->hasPermission(SharedActivityScope::PERMISSIONS[$type])) {
                        continue;
                    }
                    $deleted = $type === Team::class ? 'team.deleted' : 'appointment.deleted';
                    $visible->orWhere(fn (Builder $logs) => $logs
                        ->where('subject_type', $type)
                        ->whereIn('action', $actions)
                        ->whereIn('subject_id', SharedActivityScope::resources($type, $user->id)
                            ->where(fn (Builder $resource) => $resource->whereNull('deleted_at')
                                ->orWhere('activity_logs.action', $deleted)
                                ->orWhere('activity_logs.user_id', $user->id))
                            ->select('id')));
                }

                if ($user->hasPermission('projects.view')) {
                    $visible->orWhere(fn (Builder $logs) => $logs
                        ->where('subject_type', Project::class)
                        ->whereIn('action', self::PROJECT_ACTIONS)
                        ->whereIn('subject_id', Project::withTrashed()->forParticipant($user)
                            ->where(fn (Builder $project) => $project->whereNull('deleted_at')->orWhere('activity_logs.action', 'project.deleted'))
                            ->select('id')));
                }

                $tasks = Task::withTrashed()
                    ->where(fn (Builder $task) => $task->whereNull('deleted_at')->orWhere('activity_logs.action', 'task.deleted'))
                    ->where(function (Builder $accessibleTasks) use ($user): void {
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
     * Timeline of one project; callers must have authorized access to it.
     * Task and file entries are left out for actors who may not view tasks.
     */
    public function projectTimeline(User $actor, Project $project): LengthAwarePaginator
    {
        return ActivityLog::query()
            ->with('user:id,name')
            ->where('project_id', $project->id)
            ->when($actor->cannot('viewAny', Task::class), fn (Builder $query) => $query->where('action', 'not like', 'task.%'))
            ->orderByDesc('id')
            ->paginate(20);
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
