<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Models\Integrations\NodeCategory;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AppTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NodeCategory */
final class NodeCategoryResource extends JsonResource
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
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'icon' => $this->icon,
            'color' => $this->color,
            'sort_order' => $this->sort_order,
            'kind' => $this->kind->value,
            'is_pinned' => in_array($this->getAttribute('is_pinned'), [true, 1, '1'], true),
            'status' => $this->status,
            'status_note' => $this->status_note,
            ...resolve(AppTaxonomy::class)->of(Cast::strings($this->functions), $this->vendor),
        ];
    }
}
