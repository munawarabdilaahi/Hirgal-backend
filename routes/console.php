<?php

use App\Enums\AccountStatus;
use App\Models\Task;
use App\Notifications\TaskReminder;
use App\Policies\TaskPolicy;
use App\Services\WorkspaceTrial;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tasks:send-reminders', function (): void {
    Task::query()->where('reminder_due_at', '<=', now()->utc())->select('id')->chunkById(100, function ($tasks): void {
        foreach ($tasks as $candidate) {
            DB::transaction(function () use ($candidate): void {
                $task = Task::query()->where('reminder_due_at', '<=', now()->utc())->lockForUpdate()->find($candidate->id);
                if ($task === null) {
                    return;
                }

                $creator = $task->creator;
                if ($creator?->account_status === AccountStatus::Active
                    && TaskPolicy::isWithinScope($creator, $task)
                    && ($task->project_id === null || $creator->can('view', $task))) {
                    $creator->notify(new TaskReminder($task));
                }

                $task->timestamps = false;
                $task->update(['reminder_due_at' => null]);
            }, 3);
        }
    });
})->purpose('Send due task reminders to their creators');

Schedule::command('tasks:send-reminders')->everyMinute()->onOneServer()->withoutOverlapping(10);
Artisan::command('workspace:trial-prepare {name}', function (): int {
    if (! config('app.workspace_trials') || DB::table('users')->exists()) {
        $this->error('Prepare the trial in a dedicated workspace database before creating its administrator.');

        return 1;
    }

    $plan = DB::table('plans')->where('slug', 'business')->first();
    if ($plan === null || $plan->trial_days < 1 || DB::table('workspace_installations')->exists()) {
        $this->error('An unused workspace and a Business plan with trial days are required.');

        return 1;
    }

    DB::table('workspace_installations')->insert([
        'id' => 1,
        'name' => $this->argument('name'),
        'plan_id' => $plan->id,
    ]);

    return 0;
})->purpose('Prepare a trial in this dedicated workspace database');

Artisan::command('workspace:trial-remind', function (): void {
    app(WorkspaceTrial::class)->remind();
})->purpose('Notify workspace administrators three days before trial expiry');

if (config('app.workspace_trials')) {
    Schedule::command('workspace:trial-remind')->hourly()->onOneServer()->withoutOverlapping();
}
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('02:00')->onOneServer()->withoutOverlapping(60);
