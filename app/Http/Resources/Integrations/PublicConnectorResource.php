<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Models\Integrations\Connector;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Show an app to a public API caller, with the fields an account for it needs.
 *
 * @mixin Connector
 */
final class PublicConnectorResource extends JsonResource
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
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'auth_type' => $this->auth_type->value,
            'is_oauth' => $this->isOAuth(),
            'fields' => $this->fields,
        ];
    }
}
