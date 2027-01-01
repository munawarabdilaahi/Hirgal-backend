<?php

namespace App\Models;

use App\Events\ActivityAccessChanged;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class RolePermission extends Pivot
{
    use HasFactory;

    public $incrementing = true;

    protected static function booted(): void
    {
        $refresh = static function (self $link): void {
            foreach (UserRole::query()->where('role_id', $link->role_id)->pluck('user_id') as $userId) {
                ActivityAccessChanged::dispatch($userId);
            }
        };
        static::created($refresh);
        static::deleted($refresh);
    }

    protected $table = 'role_permissions';

    protected $fillable = [
        'role_id',
        'permission_id',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
