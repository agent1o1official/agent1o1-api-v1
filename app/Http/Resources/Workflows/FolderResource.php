<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Workflows\Folder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a folder and its sub-folders.
 *
 * @mixin Folder
 */
final class FolderResource extends JsonResource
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
            'workspace_id' => $this->workspace_id,
            'type' => $this->type->value,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'color' => $this->color,
            'position' => $this->position,
            'children' => self::collection($this->whenLoaded('children')),
            'workflow_count' => $this->whenCounted('workflows'),
            'created_at' => $this->created_at,
        ];
    }
}
