<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Models\Integrations\ConnectorCredential;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a connected account; its tokens and keys are never shown.
 *
 * @mixin ConnectorCredential
 */
final class ConnectorCredentialResource extends JsonResource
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
            // The page an app sends people back to after signing in sits outside any workspace, so it needs to know which one to return to.
            'workspace_id' => $this->workspace_id,
            'connector_id' => $this->connector_id,
            'connector' => ConnectorResource::make($this->whenLoaded('connector')),
            'name' => $this->name,
            'scope' => $this->scope->value,
            'is_default' => $this->is_default,
            'account_label' => $this->account_label,
            'created_by' => $this->created_by,
            'expires_at' => $this->expires_at,
            'needs_reconnect' => $this->isExpired() && ! $this->canRefresh(),
            'last_used_at' => $this->last_used_at,
            'last_tested_at' => $this->last_tested_at,
            'last_test_ok' => $this->last_test_ok,
            'last_test_message' => $this->last_test_message,
            'created_at' => $this->created_at,
        ];
    }
}
