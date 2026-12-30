<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;

class DeleteProjectAction
{
    /**
     * Soft-delete the project so it can be restored later.
     */
    public function execute(Project $project): Project
    {
        return DB::transaction(function () use ($project): Project {
            $project->delete();
            app(ActivityLogger::class)->recordForProject($project, 'project.deleted', $project, 'Deleted the project.');

            return $project;
        });
    }
}
