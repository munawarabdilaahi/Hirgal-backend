<?php

namespace App\Services\Report;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TaskReportService
{
    public function __construct(
        private readonly TaskService $taskService,
    ) {}

    /**
     * Count the tasks the actor may see for each project, team or person.
     *
     * A task with several teams or people counts once in each of their rows but only once in the totals.
     * Overdue and completion follow Task::progressCounts(), so cancelled tasks never affect them.
     *
     * @param  array{group: string, date_by?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{rows: array<int, array<string, int|string|null>>, totals: array<string, int|string|null>}
     */
    public function report(User $actor, array $filters): array
    {
        $tasks = $this->tasks($actor, $filters);
        $grouped = Task::query()->whereIn('tasks.id', (clone $tasks)->select('tasks.id'));

        [$id, $name, $unnamed] = match ($filters['group']) {
            'project' => ['projects.uuid', 'projects.name', 'Personal tasks'],
            'team' => ['team_links.uuid', 'team_links.name', 'No team'],
            'person' => ['people.id', 'people.name', 'Not assigned'],
        };
        match ($filters['group']) {
            'project' => $grouped->leftJoin('projects', 'projects.id', '=', 'tasks.project_id'),
            'team' => $grouped->leftJoinSub(
                DB::table('project_teams')->join('teams', 'teams.id', '=', 'project_teams.team_id')
                    ->whereNull('teams.deleted_at')->select('project_teams.project_id', 'teams.uuid', 'teams.name'),
                'team_links', 'team_links.project_id', '=', 'tasks.project_id'
            ),
            'person' => $grouped->leftJoinSub(
                DB::table('task_assignments')->join('users', 'users.id', '=', 'task_assignments.user_id')
                    ->whereNull('users.deleted_at')->select('task_assignments.task_id', 'users.id', 'users.name'),
                'people', 'people.task_id', '=', 'tasks.id'
            ),
        };

        $rows = $this->selectCounts($grouped, $actor)
            ->selectRaw("{$id} as group_id, {$name} as group_name")
            ->groupBy($id, $name)
            ->orderByRaw("{$name} is null")->orderBy($name)->orderBy($id)
            ->toBase()->get()
            ->map(fn (object $row): array => $this->row(
                $row,
                $row->group_id === null ? null : (string) $row->group_id,
                $row->group_name ?? $unnamed,
            ))->all();

        return ['rows' => $rows, 'totals' => $this->row($this->selectCounts($tasks, $actor)->toBase()->first(), null, 'All tasks')];
    }

    /**
     * @param  array{date_by?: string|null, from?: string|null, to?: string|null}  $filters
     * @return Builder<Task>
     */
    private function tasks(User $actor, array $filters): Builder
    {
        $query = $this->taskService->visibleTasks($actor);
        $dateBy = $filters['date_by'] ?? 'due';
        $column = ['due' => 'due_date', 'created' => 'created_at', 'completed' => 'completed_at'][$dateBy];
        // Due dates are calendar dates; the other two are instants that fall on a day in the actor's time zone.
        $boundary = fn (CarbonImmutable $day): string => $dateBy === 'due'
            ? $day->toDateString()
            : $day->utc()->toDateTimeString();

        if (! empty($filters['from'])) {
            $query->where($column, '>=', $boundary(CarbonImmutable::parse($filters['from'], $actor->timezone)->startOfDay()));
        }
        if (! empty($filters['to'])) {
            $query->where($column, '<', $boundary(CarbonImmutable::parse($filters['to'], $actor->timezone)->startOfDay()->addDay()));
        }

        return $query;
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    private function selectCounts(Builder $query, User $actor): Builder
    {
        $done = TaskStatus::Done->value;
        $cancelled = TaskStatus::Cancelled->value;
        $today = CarbonImmutable::today($actor->timezone)->toDateString();

        return $query->selectRaw(
            'count(*) as total,
            coalesce(sum(case when tasks.status = ? then 1 else 0 end), 0) as done,
            coalesce(sum(case when tasks.status = ? then 1 else 0 end), 0) as cancelled,
            coalesce(sum(case when tasks.status not in (?, ?) and tasks.due_date < ? then 1 else 0 end), 0) as overdue',
            [$done, $cancelled, $done, $cancelled, $today]
        );
    }

    /**
     * @return array{id: string|null, name: string, total: int, done: int, open: int, overdue: int, cancelled: int, completion: int|null}
     */
    private function row(object $counts, ?string $id, string $name): array
    {
        $done = (int) $counts->done;
        $counted = (int) $counts->total - (int) $counts->cancelled;

        return [
            'id' => $id,
            'name' => $name,
            'total' => (int) $counts->total,
            'done' => $done,
            'open' => $counted - $done,
            'overdue' => (int) $counts->overdue,
            'cancelled' => (int) $counts->cancelled,
            'completion' => $counted === 0 ? null : intdiv($done * 100, $counted),
        ];
    }
}
