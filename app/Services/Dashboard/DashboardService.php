<?php

namespace App\Services\Dashboard;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Project\ProjectService;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class DashboardService
{
    private const WEEKS = 8;

    public function __construct(
        private readonly TaskService $taskService,
        private readonly ProjectService $projectService,
    ) {}

    /**
     * Everything the dashboard counts, judged by the calendar date in the actor's time zone.
     * A section the actor may not view is null.
     *
     * @return array{today: string, active_projects: int|null, tasks: array<string, mixed>|null}
     */
    public function summary(User $actor): array
    {
        $today = CarbonImmutable::today($actor->timezone);

        return [
            'today' => $today->toDateString(),
            'active_projects' => $actor->can('viewAny', Project::class)
                ? $this->projectService->listProjects($actor, ['status' => ProjectStatus::Active->value, 'per_page' => 1])->total()
                : null,
            'tasks' => $actor->can('viewAny', Task::class) ? $this->assignedTasks($actor, $today) : null,
        ];
    }

    /**
     * @return array{
     *     by_status: array<string, int>,
     *     due_today: int,
     *     overdue: int,
     *     overdue_by_age: array{week: int, month: int, older: int},
     *     deadlines: array<int, array{date: string, count: int}>,
     *     weekly_completed: array<int, array{week_start: string, count: int}>,
     *     needs_action: array<int, array{uuid: string, title: string, status: string, due_date: string|null, project: string|null}>
     * }
     */
    private function assignedTasks(User $actor, CarbonImmutable $today): array
    {
        $assigned = $this->taskService->visibleTasks($actor)
            ->whereHas('assignees', fn (Builder $assignees) => $assignees->where('users.id', $actor->id));
        $open = (clone $assigned)->whereNotIn('status', [TaskStatus::Done, TaskStatus::Cancelled]);

        $byStatus = (clone $assigned)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $openByDueDate = (clone $open)->toBase()
            ->where('due_date', '<', $today->addDays(4)->toDateString())
            ->selectRaw('due_date, count(*) as total')->groupBy('due_date')->get()
            ->groupBy(fn (object $row): string => substr((string) $row->due_date, 0, 10))
            ->map(fn ($rows): int => (int) $rows->sum('total'));
        $overdue = $openByDueDate->filter(fn (int $count, string $date): bool => $date < $today->toDateString());
        $weekAgo = $today->subDays(7)->toDateString();
        $monthAgo = $today->subDays(30)->toDateString();

        return [
            'by_status' => collect(TaskStatus::cases())
                ->mapWithKeys(fn (TaskStatus $status): array => [$status->value => (int) ($byStatus[$status->value] ?? 0)])->all(),
            'due_today' => $openByDueDate[$today->toDateString()] ?? 0,
            'overdue' => $overdue->sum(),
            'overdue_by_age' => [
                'week' => $overdue->filter(fn (int $count, string $date): bool => $date >= $weekAgo)->sum(),
                'month' => $overdue->filter(fn (int $count, string $date): bool => $date < $weekAgo && $date >= $monthAgo)->sum(),
                'older' => $overdue->filter(fn (int $count, string $date): bool => $date < $monthAgo)->sum(),
            ],
            'deadlines' => collect(range(-3, 3))->map(fn (int $offset): array => [
                'date' => $date = $today->addDays($offset)->toDateString(),
                'count' => $openByDueDate[$date] ?? 0,
            ])->all(),
            'weekly_completed' => $this->weeklyCompleted($assigned, $today),
            'needs_action' => (clone $open)->with('project:id,name')
                ->where(fn (Builder $tasks) => $tasks->where('status', '!=', TaskStatus::Backlog)
                    ->orWhere('due_date', '<', $today->addDay()->toDateString()))
                ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')->limit(6)
                ->get(['id', 'uuid', 'title', 'status', 'due_date', 'project_id'])
                ->map(fn (Task $task): array => [
                    'uuid' => $task->uuid,
                    'title' => $task->title,
                    'status' => $task->status->value,
                    'due_date' => $task->due_date?->toDateString(),
                    'project' => $task->project?->name,
                ])->all(),
        ];
    }

    /**
     * Tasks finished in each of the last weeks, Monday to Sunday, ending with the current one.
     *
     * @param  Builder<Task>  $assigned
     * @return array<int, array{week_start: string, count: int}>
     */
    private function weeklyCompleted(Builder $assigned, CarbonImmutable $today): array
    {
        $firstWeek = $today->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::WEEKS - 1);
        $completed = (clone $assigned)->where('status', TaskStatus::Done)
            ->where('completed_at', '>=', $firstWeek->utc())
            ->toBase()->pluck('completed_at')
            ->countBy(fn (string $completedAt): string => CarbonImmutable::parse($completedAt, 'UTC')
                ->setTimezone($today->getTimezone())->startOfWeek(CarbonInterface::MONDAY)->toDateString());

        return collect(range(0, self::WEEKS - 1))->map(fn (int $week): array => [
            'week_start' => $start = $firstWeek->addWeeks($week)->toDateString(),
            'count' => $completed[$start] ?? 0,
        ])->all();
    }
}
