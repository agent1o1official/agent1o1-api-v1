<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Models\Discovery;

use App\Models\Admin\ProviderModelSync;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProviderModelSync
 */
class ProviderModelSyncResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'status' => $this->status->value,
            'trigger' => $this->trigger,
            'super_admin_id' => $this->super_admin_id,
            'found' => $this->found_count,
            'new' => $this->new_count,
            'changed' => $this->changed_count,
            'missing' => $this->missing_count,
            'price_changed' => $this->price_changed_count,
            'error' => $this->error,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
