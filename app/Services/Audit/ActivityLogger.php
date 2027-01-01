<?php

namespace App\Services\Audit;

use App\Events\ActivityChanged;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ActivityLogger
{
    /**
     * Persist an immutable audit record for a security-relevant event.
     *
     * Forensic metadata (ip_address, user_agent) is captured here and never
     * returned by ActivityLogResource.
     *
     * @param  array<string, mixed>  $properties
     */
    public function record(
        string $action,
        Model $subject,
        ?User $actor,
        string $description,
        array $properties = [],
        ?Project $project = null
    ): ActivityLog {
        $log = ActivityLog::query()->create([
            'user_id' => $actor?->id,
            'project_id' => $project?->id,
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'description' => $description,
            'properties' => $properties,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);

        if ($subject instanceof Project && in_array($action, ActivityLogService::PROJECT_ACTIONS, true)) {
            ActivityChanged::dispatch($subject->id, null, 'projects.view');
        } elseif ($subject instanceof Task && in_array($action, ActivityLogService::TASK_ACTIONS, true)) {
            ActivityChanged::dispatch($subject->project_id, $subject->creator_id, 'tasks.view');
        } elseif (
            ($subject instanceof Team && in_array($action, ['team.created', 'team.updated', 'team.deleted'], true))
            || ($subject instanceof Appointment && in_array($action, ['appointment.created', 'appointment.updated', 'appointment.deleted'], true))
        ) {
            ActivityChanged::dispatch(null, $actor?->id);
        }

        return $log;
    }

    /**
     * Record an event on the project's timeline, by default for the signed-in user.
     */
    public function recordForProject(
        Project $project,
        string $action,
        Model $subject,
        string $description,
        ?User $actor = null
    ): ActivityLog {
        return $this->record($action, $subject, $actor ?? Auth::user(), Str::limit($description, 490), project: $project);
    }
}
