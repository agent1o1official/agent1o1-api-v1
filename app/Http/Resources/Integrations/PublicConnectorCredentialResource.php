<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Models\Integrations\ConnectorCredential;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Show a connected account to a public API caller; its secrets are never shown.
 *
 * @mixin ConnectorCredential
 */
final class PublicConnectorCredentialResource extends JsonResource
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
            'connector_id' => $this->connector_id,
            'connector' => PublicConnectorResource::make($this->whenLoaded('connector')),
            'name' => $this->name,
            'is_expired' => $this->isExpired() && ! $this->canRefresh(),
            'last_used_at' => $this->last_used_at,
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
