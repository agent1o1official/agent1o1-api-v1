<?php

declare(strict_types=1);

namespace App\Http\Resources\Pages;

use App\Models\Pages\PageComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A comment thread or reply, with its author and, for a thread, its replies.
 *
 * @mixin PageComment
 */
final class PageCommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'block_id' => $this->block_id,
            'body' => $this->body,
            'author' => $this->whenLoaded('author', fn (): ?array => $this->author === null ? null : ['id' => $this->author->id, 'name' => $this->author->name]),
            'resolved_at' => $this->resolved_at,
            'resolved_by' => $this->whenLoaded('resolver', fn (): ?array => $this->resolver === null ? null : ['id' => $this->resolver->id, 'name' => $this->resolver->name]),
            'replies' => self::collection($this->whenLoaded('replies')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
