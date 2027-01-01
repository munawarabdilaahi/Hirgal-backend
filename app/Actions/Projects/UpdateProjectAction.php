<?php

namespace App\Actions\Projects;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateProjectAction
{
    /**
     * Update project metadata inside a database transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Project $project, array $data, ?User $actor = null): Project
    {
        return DB::transaction(function () use ($project, $data, $actor): Project {
            $updates = Arr::only($data, [
                'name',
                'description',
                'status',
                'priority',
                'start_date',
                'due_date',
                'settings',
            ]);

            if (array_key_exists('status', $updates)) {
                $updates['completed_at'] = $updates['status'] === ProjectStatus::Completed->value
                    ? ($project->completed_at ?? now())
                    : null;
            }

            $oldStatus = $project->status;
            $project->update($updates);

            if ($project->status !== $oldStatus) {
                app(ActivityLogger::class)->recordForProject($project, 'project.status_changed', $project, "Changed the project status to {$project->status->value}.", $actor);
            } elseif ($project->wasChanged()) {
                app(ActivityLogger::class)->recordForProject($project, 'project.updated', $project, 'Updated the project details.', $actor);
            }

            return $project->fresh();
        });
    }
}
