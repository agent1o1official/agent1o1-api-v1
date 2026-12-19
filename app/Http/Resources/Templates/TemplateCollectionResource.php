<?php

declare(strict_types=1);

namespace App\Http\Resources\Templates;

use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A template collection, with its templates in order when loaded.
 *
 * @mixin TemplateCollection
 */
final class TemplateCollectionResource extends JsonResource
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
            'category' => $this->category,
            'icon' => $this->icon,
            'color' => $this->color,
            'is_platform' => $this->workspace_id === null,
            'items_count' => $this->whenLoaded('items', fn (): int => $this->items->count()),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(fn (TemplateCollectionItem $item): array => ['id' => $item->id, 'position' => $item->position, 'template' => TemplateResource::make($item->template)])->all()),
            'created_at' => $this->created_at,
        ];
    }
}
