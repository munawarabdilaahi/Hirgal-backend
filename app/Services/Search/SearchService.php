<?php

namespace App\Services\Search;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Project\ProjectService;
use App\Services\Task\TaskService;
use App\Services\User\UserService;
use App\Support\AccountAvatar;

class SearchService
{
    private const LIMIT = 5;

    public function __construct(
        private readonly TaskService $taskService,
        private readonly ProjectService $projectService,
        private readonly UserService $userService,
    ) {}

    /**
     * Find tasks, projects and people by name, limited to what the actor may open.
     *
     * @return array{
     *     tasks: array<int, array{uuid: string, title: string, status: string, project: string|null}>,
     *     projects: array<int, array{uuid: string, name: string, status: string}>,
     *     people: array<int, array{id: int, name: string, job_title: string|null, avatar_url: string|null}>
     * }
     */
    public function search(User $actor, string $term): array
    {
        $filters = ['search' => $term, 'per_page' => self::LIMIT, 'sort_by' => 'name', 'sort_direction' => 'asc'];

        return [
            'tasks' => $this->taskService->visibleTasks($actor)->with('project:id,name')
                ->whereLike('title', "%{$term}%")
                ->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LIMIT)
                ->get(['id', 'uuid', 'title', 'status', 'project_id'])
                ->map(fn (Task $task): array => [
                    'uuid' => $task->uuid,
                    'title' => $task->title,
                    'status' => $task->status->value,
                    'project' => $task->project?->name,
                ])->all(),
            'projects' => $actor->can('viewAny', Project::class)
                ? collect($this->projectService->listProjects($actor, $filters)->items())->map(fn (Project $project): array => [
                    'uuid' => $project->uuid,
                    'name' => $project->name,
                    'status' => $project->status->value,
                ])->all()
                : [],
            'people' => $actor->can('viewDirectory', User::class)
                ? collect($this->userService->listDirectory($filters)->items())->map(fn (User $person): array => [
                    'id' => $person->id,
                    'name' => $person->name,
                    'job_title' => $person->profile?->job_title,
                    'avatar_url' => AccountAvatar::url($person->avatar_url, $person->id),
                ])->all()
                : [],
        ];
    }
}
