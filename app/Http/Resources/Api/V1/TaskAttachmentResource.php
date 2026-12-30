<?php

namespace App\Http\Resources\Api\V1;

use App\Models\TaskAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The storage path is private and never exposed.
 *
 * @mixin TaskAttachment
 */
class TaskAttachmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file_name' => $this->file_name,
            'file_size' => $this->file_size,
            'uploader_name' => $this->uploader?->name,
            'task' => ['uuid' => $this->task->uuid, 'title' => $this->task->title],
            'can_delete' => $request->user()->can('delete', $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
