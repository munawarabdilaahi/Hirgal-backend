<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid',
        'project_id',
        'milestone_id',
        'parent_id',
        'title',
        'description',
        'description_is_rich_text',
        'context',
        'department',
        'start_date',
        'remind_on',
        'reminder_due_at',
        'tags',
        'status',
        'priority',
        'creator_id',
        'due_date',
        'estimated_hours',
        'actual_hours',
        'order_column',
        'completed_at',
    ];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_date' => 'datetime',
            'start_date' => 'date',
            'remind_on' => 'date',
            'reminder_due_at' => 'datetime',
            'description_is_rich_text' => 'boolean',
            'tags' => 'array',
            'completed_at' => 'datetime',
            'estimated_hours' => 'decimal:2',
            'actual_hours' => 'decimal:2',
            'order_column' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Counts for withCount()/loadCount() on any model with a tasks relation. Cancelled tasks are
     * left out, and overdue is judged by the calendar date in the actor's time zone.
     *
     * @return array<string, Closure(Builder<Task>): Builder<Task>>
     */
    public static function progressCounts(User $actor): array
    {
        $closed = [TaskStatus::Done, TaskStatus::Cancelled];
        $today = CarbonImmutable::today($actor->timezone)->toDateString();

        return [
            'tasks as tasks_done_count' => fn (Builder $tasks): Builder => $tasks->where('status', TaskStatus::Done),
            'tasks as tasks_open_count' => fn (Builder $tasks): Builder => $tasks->whereNotIn('status', $closed),
            'tasks as tasks_overdue_count' => fn (Builder $tasks): Builder => $tasks->whereNotIn('status', $closed)->where('due_date', '<', $today),
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_assignments')
            ->withPivot('assigned_by', 'assigned_at')
            ->withTimestamps();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_followers');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function mentions(): MorphMany
    {
        return $this->morphMany(UserMention::class, 'mentionable');
    }
}
