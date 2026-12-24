<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Enums\Billing\CreditGrantSource;
use App\Models\Billing\CreditGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CreditGrant */
final class CreditGrantResource extends JsonResource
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
            'label' => $this->source->label(),
            'amount' => $this->amount,
            'remaining' => $this->remaining,
            'expires_at' => $this->expires_at,
            // A super admin's grant reason is an internal note that names the admin.
            'reason' => $this->source === CreditGrantSource::Admin ? null : $this->reason,
            'created_at' => $this->created_at,
        ];
    }
}
