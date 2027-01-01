<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;

class DeleteProjectAction
{
    /**
     * Soft-delete the project so it can be restored later.
     */
    public function execute(Project $project, ?User $actor = null): Project
    {
        return DB::transaction(function () use ($project, $actor): Project {
            $project->delete();
            app(ActivityLogger::class)->recordForProject($project, 'project.deleted', $project, 'Deleted the project.', $actor);

            return $project;
        });
    }
}
