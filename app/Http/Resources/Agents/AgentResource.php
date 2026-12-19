<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Http\Resources\Workflows\TagResource;
use App\Models\Agents\Agent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An agent's draft, with its tools and published version when loaded.
 *
 * @mixin Agent
 */
final class AgentResource extends JsonResource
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
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'instructions' => $this->instructions,
            'model_catalog_id' => $this->model_catalog_id,
            'model_source' => $this->model_source,
            'autonomy' => $this->autonomy->value,
            'test_mode' => $this->test_mode,
            'settings' => $this->abilities()->toArray(),
            'folder_id' => $this->folder_id,
            'icon' => $this->icon,
            'color' => $this->color,
            'published_version' => $this->whenLoaded('currentVersion', fn (): ?int => $this->currentVersion?->version),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'tools' => AgentToolResource::collection($this->whenLoaded('tools')),
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
