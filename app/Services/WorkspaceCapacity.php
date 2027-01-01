<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkspaceCapacity
{
    public function ensureAvailable(): void
    {
        $workspace = DB::table('workspace_installations')->lockForUpdate()->find(1);

        if ($workspace !== null) {
            $this->ensureBelowLimit($workspace->plan_id);
        }
    }

    public function lockForActivation(User $user): User
    {
        $workspace = DB::table('workspace_installations')->lockForUpdate()->find(1);
        $user = User::query()->lockForUpdate()->findOrFail($user->id);

        if ($workspace !== null && $user->account_status !== AccountStatus::Active) {
            $this->ensureBelowLimit($workspace->plan_id);
        }

        return $user;
    }

    /**
     * Called within the transaction that adds or activates the member.
     */
    private function ensureBelowLimit(int $planId): void
    {
        $limit = (int) DB::table('plans')->where('id', $planId)->lockForUpdate()->value('member_limit');
        $activeMembers = User::query()->where('account_status', AccountStatus::Active)
            ->orderBy('id')->limit($limit)->lockForUpdate()->get(['id'])->count();

        if ($activeMembers >= $limit) {
            throw ValidationException::withMessages([
                'workspace' => 'This workspace has reached its active member limit.',
            ]);
        }
    }
}
