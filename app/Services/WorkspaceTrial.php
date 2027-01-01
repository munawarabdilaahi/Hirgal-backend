<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\WorkspaceTrialEnding;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WorkspaceTrial
{
    public function startForAdministrator(User $user): void
    {
        if (! config('app.workspace_trials') || ! $user->hasRole(UserRole::SystemAdmin->value)) {
            return;
        }

        DB::transaction(function (): void {
            $workspace = DB::table('workspace_installations')->lockForUpdate()->find(1);

            if ($workspace === null || $workspace->trial_started_at !== null) {
                return;
            }

            $days = (int) DB::table('plans')->where('id', $workspace->plan_id)->value('trial_days');
            $now = now();

            DB::table('workspace_installations')->where('id', 1)->update([
                'trial_started_at' => $now,
                'trial_ends_at' => $now->copy()->addDays($days),
            ]);
        }, 3);
    }

    public function isReadOnly(): bool
    {
        if (! config('app.workspace_trials')) {
            return false;
        }

        $endsAt = DB::table('workspace_installations')->where('id', 1)->value('trial_ends_at');

        return $endsAt !== null && Carbon::parse($endsAt)->isPast();
    }

    public function remind(): void
    {
        if (! config('app.workspace_trials')) {
            return;
        }

        DB::transaction(function (): void {
            $workspace = DB::table('workspace_installations')->lockForUpdate()->find(1);

            if ($workspace?->trial_ends_at === null || $workspace->trial_reminder_sent_at !== null) {
                return;
            }

            $end = Carbon::parse($workspace->trial_ends_at);
            $now = now();
            if ($end->lte($now) || $end->gt($now->copy()->addDays(3))) {
                return;
            }

            $admins = User::query()->where('account_status', AccountStatus::Active->value)
                ->whereHas('roles', fn ($roles) => $roles->where('slug', UserRole::SystemAdmin->value))
                ->get();

            foreach ($admins as $admin) {
                $admin->notify(new WorkspaceTrialEnding($end->utc()->format('Y-m-d H:i').' UTC'));
            }

            if ($admins->isNotEmpty()) {
                DB::table('workspace_installations')->where('id', 1)->update(['trial_reminder_sent_at' => $now]);
            }
        }, 3);
    }
}
