<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Models\Discovery;

use App\Models\Admin\ProviderModelSync;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One provider on the discovery screen: whether it can be listed, its last
 * sync and what it has staged. Never says anything about its key beyond
 * whether there is one.
 *
 * @property array{provider: string, label: string, driver: string, available: bool, paused: bool, last_sync: ?ProviderModelSync, counts: array<string, int>} $resource
 */
class DiscoveryProviderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sync = $this->resource['last_sync'];

        return [
            'provider' => $this->resource['provider'],
            'label' => $this->resource['label'],
            'driver' => $this->resource['driver'],
            'available' => $this->resource['available'],
            'paused' => $this->resource['paused'],
            'last_sync' => $sync === null ? null : [
                'id' => $sync->id,
                'status' => $sync->status->value,
                'finished_at' => $sync->finished_at,
                'found' => $sync->found_count,
                'new' => $sync->new_count,
                'changed' => $sync->changed_count,
                'missing' => $sync->missing_count,
                'price_changed' => $sync->price_changed_count,
                'error' => $sync->error,
            ],
            'counts' => $this->resource['counts'],
        ];
    }
}
