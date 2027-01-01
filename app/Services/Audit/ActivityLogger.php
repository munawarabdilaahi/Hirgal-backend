<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Models\Project;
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
        return ActivityLog::query()->create([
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
