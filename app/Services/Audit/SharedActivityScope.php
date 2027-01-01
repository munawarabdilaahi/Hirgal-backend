<?php

namespace App\Services\Audit;

use App\Models\Appointment;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

final class SharedActivityScope
{
    public const ACTIONS = [
        Team::class => ['team.created', 'team.updated', 'team.deleted'],
        Appointment::class => ['appointment.created', 'appointment.updated', 'appointment.deleted'],
    ];

    public const PERMISSIONS = [
        Team::class => 'teams.view',
        Appointment::class => 'appointments.view',
    ];

    /** Use the same scope for one timeline and for the correlated broadcast audience. */
    public static function resources(string $type, int|Expression $userId): Builder
    {
        $project = fn (Builder $query) => $query->where('owner_id', $userId)
            ->orWhereHas('projectMembers', fn (Builder $members) => $members->where('user_id', $userId));
        $roster = fn (Builder $query) => $query->where('leader_id', $userId)
            ->orWhereHas('teamMembers', fn (Builder $members) => $members->where('user_id', $userId));

        if ($type === Team::class) {
            return Team::withTrashed()->where(fn (Builder $team) => $team
                ->where($roster)->orWhereHas('projects', $project));
        }

        return Appointment::withTrashed()->where(fn (Builder $appointment) => $appointment
            ->whereHas('project', $project)
            ->orWhere(fn (Builder $group) => $group->whereNull('project_id')->whereHas('team', $roster))
            ->orWhere(fn (Builder $personal) => $personal->whereNull('project_id')->whereNull('team_id')
                ->where(fn (Builder $people) => $people->where('organizer_id', $userId)
                    ->orWhereHas('participantRecords', fn (Builder $participants) => $participants
                        ->where('user_id', $userId)->whereNull('removed_at')))));
    }
}
