<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Workflows\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a tag.
 *
 * @mixin Tag
 */
final class TagResource extends JsonResource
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
            'name' => $this->name,
            'color' => $this->color,
            'workflow_count' => $this->whenCounted('workflows'),
            'created_at' => $this->created_at,
        ];
    }
}
