<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ProjectMilestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProjectMilestone
 */
class ProjectMilestoneResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'description' => $this->description,
            'due_date' => $this->due_date->toDateString(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'progress' => $this->when(
                array_key_exists('tasks_done_count', $this->resource->getAttributes()),
                fn () => [
                    'done' => (int) $this->tasks_done_count,
                    'open' => (int) $this->tasks_open_count,
                    'overdue' => (int) $this->tasks_overdue_count,
                ]
            ),
        ];
    }
}
