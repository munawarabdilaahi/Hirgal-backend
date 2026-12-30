<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProjectMilestoneService
{
    public function __construct(
        protected ActivityLogger $activity,
    ) {}

    /**
     * @return Collection<int, ProjectMilestone>
     */
    public function list(User $actor, Project $project): Collection
    {
        return $project->milestones()
            ->when($actor->can('viewAny', Task::class), fn ($query) => $query->withCount(Task::progressCounts($actor)))
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, Project $project, array $data): ProjectMilestone
    {
        return DB::transaction(function () use ($actor, $project, $data): ProjectMilestone {
            $milestone = $project->milestones()->create([
                ...Arr::only($data, ['title', 'description', 'due_date']),
                'completed_at' => ($data['completed'] ?? false) ? now() : null,
            ]);
            $this->activity->recordForProject($project, 'milestone.created', $milestone, "Added milestone \"{$milestone->title}\".", $actor);

            return $milestone;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, ProjectMilestone $milestone, array $data): ProjectMilestone
    {
        return DB::transaction(function () use ($actor, $milestone, $data): ProjectMilestone {
            $wasCompleted = $milestone->completed_at !== null;
            $milestone->fill(Arr::only($data, ['title', 'description', 'due_date']));

            if (array_key_exists('completed', $data)) {
                $milestone->completed_at = $data['completed'] ? ($milestone->completed_at ?? now()) : null;
            }

            if ($milestone->isDirty()) {
                $milestone->save();
                $isCompleted = $milestone->completed_at !== null;
                [$action, $verb] = match (true) {
                    $isCompleted && ! $wasCompleted => ['milestone.completed', 'Completed'],
                    $wasCompleted && ! $isCompleted => ['milestone.reopened', 'Reopened'],
                    default => ['milestone.updated', 'Updated'],
                };
                $this->activity->recordForProject($milestone->project, $action, $milestone, "{$verb} milestone \"{$milestone->title}\".", $actor);
            }

            return $milestone;
        });
    }

    public function delete(User $actor, ProjectMilestone $milestone): void
    {
        DB::transaction(function () use ($actor, $milestone): void {
            $milestone->delete();
            $this->activity->recordForProject($milestone->project, 'milestone.deleted', $milestone, "Deleted milestone \"{$milestone->title}\".", $actor);
        });
    }
}
