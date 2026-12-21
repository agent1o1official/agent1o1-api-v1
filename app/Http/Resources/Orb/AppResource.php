<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Data\Orb\OrbApp;
use App\Enums\Integrations\ConnectorCredentialScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An app Orb can work in, and the account it uses there.
 *
 * @property OrbApp $resource
 */
final class AppResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $account = $this->resource->account;

        return [
            'key' => $this->resource->connector->key,
            'name' => $this->resource->connector->name,
            'icon' => $this->resource->connector->icon,
            'color' => $this->resource->connector->color,
            'connected' => $account !== null,
            'account' => $account?->name,
            'shared' => $account?->scope === ConnectorCredentialScope::Team,
        ];
    }
}
