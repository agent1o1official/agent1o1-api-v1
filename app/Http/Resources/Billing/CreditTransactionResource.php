<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Models\Billing\CreditTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CreditTransaction */
final class CreditTransactionResource extends JsonResource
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
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'credits' => $this->credits,
            'debt_credits' => $this->debt_credits,
            'reason' => $this->reason,
            'created_at' => $this->created_at,
        ];
    }
}
