<?php

namespace App\Http\Resources\Api\V1;

use App\Models\TaskComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TaskComment */
class TaskCommentResource extends JsonResource
{
    /**
     * @return array{id: int, body: string, author_name: string, created_at: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author_name' => $this->author->name,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
