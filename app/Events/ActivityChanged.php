<?php

namespace App\Events;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\Audit\SharedActivityScope;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;

class ActivityChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(
        private readonly ?int $projectId,
        private readonly ?int $personalUserId,
        private readonly ?string $permission = null,
        private readonly ?string $sharedType = null,
        private readonly ?int $sharedId = null,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $users = User::query()->whereHas('roles', fn (Builder $roles) => $roles
            ->where('slug', UserRole::SystemAdmin->value)
            ->orWhereHas('permissions', fn (Builder $permissions) => $permissions->where('slug', 'audit.view')));

        if ($this->sharedType !== null && $this->sharedId !== null) {
            $permission = SharedActivityScope::PERMISSIONS[$this->sharedType];
            $resources = SharedActivityScope::resources($this->sharedType, DB::raw('users.id'))->whereKey($this->sharedId);
            $users->orWhere(fn (Builder $viewers) => $viewers
                ->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('slug', $permission))
                ->whereExists($resources->toBase()));
        } elseif ($this->projectId !== null && $this->permission !== null) {
            $users->orWhere(fn (Builder $participants) => $participants
                ->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('slug', $this->permission))
                ->where(fn (Builder $scope) => $scope
                    ->whereIn('id', Project::withTrashed()->whereKey($this->projectId)->select('owner_id'))
                    ->orWhereIn('id', ProjectMember::query()->where('project_id', $this->projectId)->select('user_id'))));
        } elseif ($this->personalUserId !== null) {
            $users->orWhere('id', $this->personalUserId);
        }

        return $users->pluck('id')->map(fn (int $id): PrivateChannel => new PrivateChannel('users.'.$id))->all();
    }

    public function broadcastAs(): string
    {
        return 'activity.changed';
    }

    /** @return array{} */
    public function broadcastWith(): array
    {
        return [];
    }
}
