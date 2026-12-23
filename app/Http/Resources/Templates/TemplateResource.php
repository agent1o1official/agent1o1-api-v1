<?php

declare(strict_types=1);

namespace App\Http\Resources\Templates;

use App\Models\Templates\Template;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A template as a card in the catalogue; its content only when one is read, or when a list asks for it.
 *
 * @mixin Template
 */
final class TemplateResource extends JsonResource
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
            'type' => $this->type->value,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'category' => $this->category,
            'icon' => $this->icon,
            'color' => $this->color,
            'is_platform' => $this->workspace_id === null,
            'is_featured' => $this->is_featured,
            'is_recommended' => (bool) ($this->getAttributes()['is_recommended'] ?? false),
            'usage_count' => $this->usage_count,
            'content' => $this->when($request->route('template') !== null || $request->boolean('with_content'), fn (): array => $this->content),
            'created_at' => $this->created_at,
        ];
    }
}
