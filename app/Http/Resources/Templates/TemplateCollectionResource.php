<?php

declare(strict_types=1);

namespace App\Http\Resources\Templates;

use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use Illuminate\Database\Eloquent\Collection;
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
            'items_count' => $this->whenLoaded('items', fn (): int => $this->shownItems()->count()),
            'items' => $this->whenLoaded('items', fn (): array => $this->shownItems()->map(fn (TemplateCollectionItem $item): array => ['id' => $item->id, 'position' => $item->position, 'template' => TemplateResource::make($item->template)])->values()->all()),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Get the items whose template can still be shown: not deleted, and not hidden from everyone.
     *
     * @return Collection<int, TemplateCollectionItem>
     */
    private function shownItems(): Collection
    {
        return $this->items->filter(function (TemplateCollectionItem $item): bool {
            $template = $item->getRelation('template');

            return $template instanceof Template && ($template->workspace_id !== null || $template->hidden_at === null);
        });
    }
}
