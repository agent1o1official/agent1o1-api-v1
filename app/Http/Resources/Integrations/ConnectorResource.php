<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Models\Integrations\Connector;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Connector */
final class ConnectorResource extends JsonResource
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
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'color' => $this->color,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'auth_type' => $this->auth_type->value,
            'fields' => $this->fields,
            'scopes' => $this->oauth['scopes'] ?? [],
            'is_featured' => $this->is_featured,
            'is_configured' => $this->isConfigured(),
        ];
    }
}
