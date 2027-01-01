<?php

use App\Http\Controllers\Api\V1\Activity\ActivityLogController;
use App\Http\Controllers\Api\V1\Appointments\AppointmentController;
use App\Http\Controllers\Api\V1\Auth\AccountSettingsController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Habits\HabitController;
use App\Http\Controllers\Api\V1\Habits\HabitLogController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\V1\Projects\ProjectController;
use App\Http\Controllers\Api\V1\Projects\ProjectMemberController;
use App\Http\Controllers\Api\V1\Projects\ProjectMilestoneController;
use App\Http\Controllers\Api\V1\Projects\ProjectTeamController;
use App\Http\Controllers\Api\V1\Reports\TaskReportController;
use App\Http\Controllers\Api\V1\Search\SearchController;
use App\Http\Controllers\Api\V1\Tasks\TaskAssignmentController;
use App\Http\Controllers\Api\V1\Tasks\TaskAttachmentController;
use App\Http\Controllers\Api\V1\Tasks\TaskCommentController;
use App\Http\Controllers\Api\V1\Tasks\TaskController;
use App\Http\Controllers\Api\V1\Teams\TeamController;
use App\Http\Controllers\Api\V1\Teams\TeamMemberController;
use App\Http\Controllers\Api\V1\User\UserController;
use App\Http\Controllers\Api\V1\User\UserInvitationController;
use App\Http\Middleware\EnforceWorkspaceTrial;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Hirgal Backend
|--------------------------------------------------------------------------
|
| Version 1.0 (v1) API Routes
|
*/

Route::prefix('v1')->group(function (): void {
    // Health Check
    Route::get('/health', HealthController::class)->name('api.v1.health');

    /*
    |----------------------------------------------------------------------
    | Public Authentication & Onboarding Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])
            ->middleware(['throttle:10,1', EnforceWorkspaceTrial::class])
            ->name('api.v1.auth.register');

        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('api.v1.auth.login');

        Route::post('/two-factor/verify', [AuthController::class, 'verifyTwoFactor'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.two-factor.verify');

        Route::post('/two-factor/recovery', [AuthController::class, 'verifyRecoveryCode'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.two-factor.recovery');

        Route::post('/two-factor-challenge', [AuthController::class, 'verifyTwoFactor'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.two-factor-challenge');

        Route::post('/two-factor/cancel', [AuthController::class, 'cancelTwoFactor'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.two-factor.cancel');

        Route::post('/forgot-password', [PasswordController::class, 'forgotPassword'])
            ->middleware('throttle:password-reset-request')
            ->name('api.v1.auth.forgot-password');

        Route::post('/reset-password', [PasswordController::class, 'resetPassword'])
            ->middleware('throttle:password-reset')
            ->name('api.v1.auth.reset-password');
    });

    // Public invitation inspection & acceptance
    Route::prefix('invitations')->group(function (): void {
        Route::post('/inspect', [InvitationController::class, 'inspect'])
            ->middleware('throttle:30,1')
            ->name('api.v1.invitations.inspect');

        Route::post('/accept', [InvitationController::class, 'accept'])->middleware(EnforceWorkspaceTrial::class)
            ->middleware('throttle:10,1')
            ->name('api.v1.invitations.accept');
    });

    // Short-lived signed avatar links. Signatures are validated by the
    // framework; the route is intentionally outside the auth group so that
    // <img> requests work in both cookie and bearer-token sessions.
    Route::get('/account/avatars/{user}/{version}', [AccountSettingsController::class, 'avatar'])
        ->middleware('signed')
        ->whereNumber('user')
        ->where('version', '[A-Za-z0-9-]+')
        ->name('api.v1.account.avatar');

    /*
    |----------------------------------------------------------------------
    | Protected Routes (Authenticated & Active Account)
    |----------------------------------------------------------------------
    */
    Route::middleware(['auth:sanctum', 'account.active', EnforceWorkspaceTrial::class])->group(function (): void {
        // Authenticated Session & Profile
        Route::prefix('auth')->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('api.v1.auth.logout-all');
            Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::put('/me/profile', [AuthController::class, 'updateProfile'])->name('api.v1.auth.update-profile');
            Route::post('/change-password', [PasswordController::class, 'changePassword'])->name('api.v1.auth.change-password');

            // Personal account settings. Every endpoint is scoped to the
            // authenticated user; no user identifier is accepted from the client.
            Route::get('/me/sessions', [AccountSettingsController::class, 'sessions'])->name('api.v1.account.sessions');
            Route::post('/me/sessions/revoke', [AccountSettingsController::class, 'revoke'])
                ->middleware('throttle:10,1')->name('api.v1.account.sessions.revoke');
            Route::get('/me/security-activity', [AccountSettingsController::class, 'securityActivity'])->name('api.v1.account.security-activity');
            Route::post('/me/export', [AccountSettingsController::class, 'export'])
                ->middleware('throttle:5,1')->name('api.v1.account.export');
            Route::post('/me/avatar', [AccountSettingsController::class, 'uploadAvatar'])
                ->middleware('throttle:10,1')->name('api.v1.account.avatar.upload');
            Route::delete('/me/avatar', [AccountSettingsController::class, 'removeAvatar'])
                ->middleware('throttle:10,1')->name('api.v1.account.avatar.remove');
            Route::post('/me/email-change', [AccountSettingsController::class, 'requestEmailChange'])
                ->middleware('throttle:3,1')->name('api.v1.account.email-change');
            Route::post('/me/email-change/confirm', [AccountSettingsController::class, 'confirmEmailChange'])
                ->middleware('throttle:5,1')->name('api.v1.account.email-change.confirm');
            Route::post('/me/two-factor/setup', [AccountSettingsController::class, 'setupTwoFactor'])
                ->middleware('throttle:5,1')->name('api.v1.account.two-factor.setup');
            Route::post('/me/two-factor/confirm', [AccountSettingsController::class, 'confirmTwoFactor'])
                ->middleware('throttle:5,1')->name('api.v1.account.two-factor.confirm');
            Route::delete('/me/two-factor', [AccountSettingsController::class, 'disableTwoFactor'])
                ->middleware('throttle:5,1')->name('api.v1.account.two-factor.disable');
            Route::post('/me/two-factor/recovery-codes', [AccountSettingsController::class, 'regenerateRecoveryCodes'])
                ->middleware('throttle:5,1')->name('api.v1.account.two-factor.recovery-codes');
            Route::post('/me/deactivate', [AccountSettingsController::class, 'deactivate'])
                ->middleware('throttle:3,1')->name('api.v1.account.deactivate');
            Route::delete('/me', [AccountSettingsController::class, 'destroy'])
                ->middleware('throttle:3,1')->name('api.v1.account.destroy');
        });

        // User Management
        Route::prefix('users')->group(function (): void {
            Route::get('/', [UserController::class, 'index'])->name('api.v1.users.index');
            Route::post('/', [UserController::class, 'store'])->name('api.v1.users.store');
            Route::get('/directory', [UserController::class, 'directory'])->name('api.v1.users.directory');
            Route::get('/{id}', [UserController::class, 'show'])->name('api.v1.users.show');
            Route::put('/{id}', [UserController::class, 'update'])->name('api.v1.users.update');
            Route::post('/{id}/activate', [UserController::class, 'activate'])->name('api.v1.users.activate');
            Route::post('/{id}/deactivate', [UserController::class, 'deactivate'])->name('api.v1.users.deactivate');
        });

        // Appointments & scheduling (Phase 7).
        Route::prefix('appointments')->group(function (): void {
            Route::get('/', [AppointmentController::class, 'index'])->name('api.v1.appointments.index');
            Route::post('/', [AppointmentController::class, 'store'])->middleware('throttle:invitations')->name('api.v1.appointments.store');
            Route::get('/calendar', [AppointmentController::class, 'calendar'])->name('api.v1.appointments.calendar');
            Route::post('/admin/{uuid}/view', [AppointmentController::class, 'adminShow'])->name('api.v1.appointments.admin.show');
            Route::get('/{appointment:uuid}', [AppointmentController::class, 'show'])->name('api.v1.appointments.show');
            Route::put('/{appointment:uuid}', [AppointmentController::class, 'update'])->name('api.v1.appointments.update');
            Route::post('/{appointment:uuid}/cancel', [AppointmentController::class, 'cancel'])->name('api.v1.appointments.cancel');
            Route::delete('/{appointment:uuid}', [AppointmentController::class, 'destroy'])->name('api.v1.appointments.destroy');
            Route::get('/{appointment:uuid}/participants', [AppointmentController::class, 'participants'])->name('api.v1.appointments.participants.index');
            Route::post('/{appointment:uuid}/participants', [AppointmentController::class, 'addParticipant'])->middleware('throttle:invitations')->name('api.v1.appointments.participants.store');
            Route::delete('/{appointment:uuid}/participants/{user}', [AppointmentController::class, 'removeParticipant'])->whereNumber('user')->name('api.v1.appointments.participants.destroy');
            Route::put('/{appointment:uuid}/rsvp', [AppointmentController::class, 'respond'])->name('api.v1.appointments.rsvp');
        });

        // Habit Tracker (Phase 8).
        Route::prefix('habits')->group(function (): void {
            Route::get('/', [HabitController::class, 'index'])->name('api.v1.habits.index');
            Route::post('/', [HabitController::class, 'store'])->name('api.v1.habits.store');
            Route::get('/daily-overview', [HabitController::class, 'dailyOverview'])->name('api.v1.habits.daily-overview');
            Route::get('/activity', [HabitController::class, 'activity'])->name('api.v1.habits.activity');
            Route::get('/{uuid}', [HabitController::class, 'show'])->name('api.v1.habits.show');
            Route::put('/{uuid}', [HabitController::class, 'update'])->name('api.v1.habits.update');
            Route::delete('/{uuid}', [HabitController::class, 'destroy'])->name('api.v1.habits.destroy');
            Route::post('/{uuid}/archive', [HabitController::class, 'archive'])->name('api.v1.habits.archive');
            Route::post('/{uuid}/restore', [HabitController::class, 'restore'])->name('api.v1.habits.restore');
            Route::get('/{uuid}/logs', [HabitLogController::class, 'index'])->name('api.v1.habits.logs.index');
            Route::post('/{uuid}/logs', [HabitLogController::class, 'store'])->name('api.v1.habits.logs.store');
            Route::delete('/{uuid}/logs/{date}', [HabitLogController::class, 'destroy'])->name('api.v1.habits.logs.destroy');
        });

        // User Invitation Management
        Route::prefix('invitations')->group(function (): void {
            Route::get('/', [UserInvitationController::class, 'index'])->name('api.v1.invitations.index');
            Route::get('/roles', [UserInvitationController::class, 'roles'])->name('api.v1.invitations.roles');
            Route::post('/', [UserInvitationController::class, 'store'])
                ->middleware('throttle:invitations')
                ->name('api.v1.invitations.store');
            Route::post('/{id}/resend', [UserInvitationController::class, 'resend'])
                ->whereNumber('id')
                ->middleware('throttle:invitations')
                ->name('api.v1.invitations.resend');
            Route::delete('/{id}', [UserInvitationController::class, 'destroy'])->whereNumber('id')->name('api.v1.invitations.destroy');
        });

        /*
        |----------------------------------------------------------------------
        | Project Management (Phase 6)
        |----------------------------------------------------------------------
        */
        Route::prefix('projects')->group(function (): void {
            Route::get('/', [ProjectController::class, 'index'])->name('api.v1.projects.index');
            Route::post('/', [ProjectController::class, 'store'])->name('api.v1.projects.store');
            Route::get('/{project}', [ProjectController::class, 'show'])->name('api.v1.projects.show');
            Route::put('/{project}', [ProjectController::class, 'update'])->name('api.v1.projects.update');
            Route::post('/{project}/archive', [ProjectController::class, 'archive'])->name('api.v1.projects.archive');
            Route::post('/{project}/restore', [ProjectController::class, 'restore'])
                ->withTrashed()
                ->name('api.v1.projects.restore');
            Route::delete('/{project}', [ProjectController::class, 'destroy'])->name('api.v1.projects.destroy');

            // Project contextual membership
            Route::get('/{project}/members', [ProjectMemberController::class, 'index'])->name('api.v1.projects.members.index');
            Route::post('/{project}/members', [ProjectMemberController::class, 'store'])->name('api.v1.projects.members.store');
            Route::put('/{project}/members/{member}', [ProjectMemberController::class, 'update'])->name('api.v1.projects.members.update');
            Route::delete('/{project}/members/{member}', [ProjectMemberController::class, 'destroy'])->name('api.v1.projects.members.destroy');

            // Team allocation
            Route::get('/{project}/teams', [ProjectTeamController::class, 'index'])->name('api.v1.projects.teams.index');
            Route::post('/{project}/teams/{team}', [ProjectTeamController::class, 'store'])->name('api.v1.projects.teams.store');
            Route::delete('/{project}/teams/{team}', [ProjectTeamController::class, 'destroy'])->name('api.v1.projects.teams.destroy');

            // Milestones, task files and timeline
            Route::scopeBindings()->group(function (): void {
                Route::get('/{project}/milestones', [ProjectMilestoneController::class, 'index'])->name('api.v1.projects.milestones.index');
                Route::post('/{project}/milestones', [ProjectMilestoneController::class, 'store'])->name('api.v1.projects.milestones.store');
                Route::put('/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'update'])->name('api.v1.projects.milestones.update');
                Route::delete('/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'destroy'])->name('api.v1.projects.milestones.destroy');
            });
            Route::get('/{project}/files', [TaskAttachmentController::class, 'project'])->name('api.v1.projects.files.index');
            Route::get('/{project}/activity', [ActivityLogController::class, 'project'])->name('api.v1.projects.activity.index');

            // Task creation nested under the project
            Route::post('/{project}/tasks', [TaskController::class, 'store'])->name('api.v1.projects.tasks.store');
        });

        /*
        |----------------------------------------------------------------------
        | Team Management (Phase 6)
        |----------------------------------------------------------------------
        */
        Route::prefix('teams')->group(function (): void {
            Route::get('/', [TeamController::class, 'index'])->name('api.v1.teams.index');
            Route::post('/', [TeamController::class, 'store'])->name('api.v1.teams.store');
            Route::get('/{team}', [TeamController::class, 'show'])->name('api.v1.teams.show');
            Route::put('/{team}', [TeamController::class, 'update'])->name('api.v1.teams.update');
            Route::delete('/{team}', [TeamController::class, 'destroy'])->name('api.v1.teams.destroy');

            // Team contextual membership
            Route::get('/{team}/members', [TeamMemberController::class, 'index'])->name('api.v1.teams.members.index');
            Route::post('/{team}/members', [TeamMemberController::class, 'store'])->name('api.v1.teams.members.store');
            Route::put('/{team}/members/{member}', [TeamMemberController::class, 'update'])->name('api.v1.teams.members.update');
            Route::delete('/{team}/members/{member}', [TeamMemberController::class, 'destroy'])->name('api.v1.teams.members.destroy');
        });

        /*
        |----------------------------------------------------------------------
        | Task Management (Phase 6)
        |----------------------------------------------------------------------
        */
        Route::prefix('tasks')->group(function (): void {
            Route::get('/', [TaskController::class, 'index'])->name('api.v1.tasks.index');
            Route::post('/', [TaskController::class, 'store'])->name('api.v1.tasks.store');
            Route::get('/assignees', [TaskAssignmentController::class, 'index'])->name('api.v1.tasks.assignees');
            Route::get('/{task}', [TaskController::class, 'show'])->name('api.v1.tasks.show');
            Route::get('/{task}/comments', [TaskCommentController::class, 'index'])->name('api.v1.tasks.comments.index');
            Route::post('/{task}/comments', [TaskCommentController::class, 'store'])->name('api.v1.tasks.comments.store');
            Route::scopeBindings()->group(function (): void {
                Route::get('/{task}/attachments', [TaskAttachmentController::class, 'index'])->name('api.v1.tasks.attachments.index');
                Route::post('/{task}/attachments', [TaskAttachmentController::class, 'store'])->middleware('throttle:20,1')->name('api.v1.tasks.attachments.store');
                Route::get('/{task}/attachments/{attachment}', [TaskAttachmentController::class, 'download'])->name('api.v1.tasks.attachments.download');
                Route::delete('/{task}/attachments/{attachment}', [TaskAttachmentController::class, 'destroy'])->name('api.v1.tasks.attachments.destroy');
            });
            Route::put('/{task}', [TaskController::class, 'update'])->name('api.v1.tasks.update');
            Route::delete('/{task}', [TaskController::class, 'destroy'])->name('api.v1.tasks.destroy');
            Route::post('/{task}/assign', [TaskAssignmentController::class, 'store'])->name('api.v1.tasks.assign');
            Route::delete('/{task}/assignees/{user}', [TaskAssignmentController::class, 'destroy'])->name('api.v1.tasks.unassign');
        });

        // Dashboard summary, task reports and global search
        Route::get('/dashboard/summary', DashboardController::class)->name('api.v1.dashboard.summary');
        Route::get('/reports/tasks', [TaskReportController::class, 'index'])->name('api.v1.reports.tasks.index');
        Route::get('/reports/tasks/export', [TaskReportController::class, 'export'])->name('api.v1.reports.tasks.export');
        Route::get('/search', SearchController::class)->name('api.v1.search');

        // Activity Audit (Phase 9). Read-only; audit records are append-only
        // and have no create/update/delete endpoints by design.
        Route::prefix('activity-logs')->group(function (): void {
            Route::get('/', [ActivityLogController::class, 'index'])->name('api.v1.activity-logs.index');
            Route::get('/my', [ActivityLogController::class, 'my'])->name('api.v1.activity-logs.my');
        });

        // Notifications Inbox (Phase 9 Module B). Recipient ownership is
        // enforced in SQL; static paths are registered before {id} routes.
        Route::prefix('notifications')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])->name('api.v1.notifications.index');
            Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->name('api.v1.notifications.unread-count');
            Route::patch('/read-all', [NotificationController::class, 'readAll'])->name('api.v1.notifications.read-all');
            Route::patch('/{id}/read', [NotificationController::class, 'markRead'])->name('api.v1.notifications.read');
            Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('api.v1.notifications.destroy');
        });
    });
});
