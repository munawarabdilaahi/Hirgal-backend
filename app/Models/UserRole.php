<?php

namespace App\Models;

use App\Events\ActivityAccessChanged;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class UserRole extends Pivot
{
    use HasFactory;

    public $incrementing = true;

    protected static function booted(): void
    {
        $refresh = static function (self $link): void {
            ActivityAccessChanged::dispatch($link->user_id);
        };
        static::created($refresh);
        static::deleted($refresh);
    }

    protected $table = 'user_roles';

    protected $fillable = [
        'user_id',
        'role_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
