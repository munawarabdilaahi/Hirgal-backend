<?php

namespace App\Http\Resources\Api\V1;

use App\Models\TaskComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin TaskComment */
class TaskCommentResource extends JsonResource
{
    /**
     * @return array{id: int, body: string, author_name: string, created_at: string, reply_to: array{id: int, author_name: string, excerpt: string}|null}
     */
    public function toArray(Request $request): array
    {
        $parent = $this->parent;

        return [
            'id' => $this->id,
            'body' => $this->body,
            'author_name' => $this->author->name,
            'created_at' => $this->created_at->toIso8601String(),
            'reply_to' => $parent ? [
                'id' => $parent->id,
                'author_name' => $parent->author->name,
                'excerpt' => Str::limit($parent->body, 160),
            ] : null,
        ];
    }
}
