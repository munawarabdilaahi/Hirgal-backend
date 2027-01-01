<?php

namespace App\Policies;

use App\Enums\ProjectMemberRole;
use App\Models\TaskAttachment;
use App\Models\User;

class TaskAttachmentPolicy
{
    /**
     * The uploader may remove a file while they can still update its task.
     * Project owners and leads may remove any file in the project.
     */
    public function delete(User $actor, TaskAttachment $attachment): bool
    {
        $task = $attachment->task;

        if ($attachment->user_id === $actor->id && $actor->can('update', $task)) {
            return true;
        }

        return in_array(ProjectPolicy::contextualRole($actor, $task->project), [
            ProjectMemberRole::Owner,
            ProjectMemberRole::Lead,
        ], true);
    }
}
