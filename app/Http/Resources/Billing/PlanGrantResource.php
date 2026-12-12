<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Models\Billing\PlanGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PlanGrant */
final class PlanGrantResource extends JsonResource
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
            'source' => $this->source->value,
            'status' => $this->status->value,
            'price_cents' => $this->price_cents,
            'currency' => $this->currency,
            'gateway' => $this->gateway?->value,
            'granted_at' => $this->granted_at,
            'expires_at' => $this->expires_at,
            'plan' => PlanResource::make($this->whenLoaded('plan')),
        ];
    }
}
