<?php

namespace App\Actions\User;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\WorkspaceCapacity;
use Illuminate\Support\Facades\DB;

class ActivateUserAction
{
    /**
     * Activate a user account.
     */
    public function execute(User $targetUser): User
    {
        return DB::transaction(function () use ($targetUser): User {
            $targetUser = app(WorkspaceCapacity::class)->lockForActivation($targetUser);
            $targetUser->update([
                'account_status' => AccountStatus::Active,
            ]);

            return $targetUser->fresh(['roles.permissions', 'profile']);
        }, 3);
    }
}
