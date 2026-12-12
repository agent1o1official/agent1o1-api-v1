<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Models\Billing\CreditPack;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CreditPack */
final class CreditPackResource extends JsonResource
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
            'pack_key' => $this->pack_key,
            'credits_amount' => $this->credits_amount,
            'price_cents' => $this->price_cents,
            'currency' => $this->currency,
            'gateway' => $this->gateway?->value,
            'status' => $this->status->value,
            'purchased_at' => $this->purchased_at,
            'created_at' => $this->created_at,
        ];
    }
}
