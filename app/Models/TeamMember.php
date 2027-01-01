<?php

namespace App\Models;

use App\Enums\TeamMemberRole;
use App\Events\ActivityAccessChanged;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMember extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        $refresh = static function (self $member): void {
            ActivityAccessChanged::dispatch($member->user_id);
        };
        static::created($refresh);
        static::deleted($refresh);
    }

    protected $fillable = [
        'team_id',
        'user_id',
        'role',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => TeamMemberRole::class,
            'joined_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
