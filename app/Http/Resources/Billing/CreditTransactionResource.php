<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Models\Billing\CreditGrant;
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
            'overage_credits' => $this->overage_credits,
            'debt_credits' => $this->debt_credits,
            'paid_by' => $this->whenLoaded('allocations', $this->paidBy(...)),
            'reason' => $this->reason,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Get what each kind of credit paid towards the charge, largest part first.
     *
     * @return list<array{source: string, credits: int}>
     */
    private function paidBy(): array
    {
        $paid = [];

        foreach ($this->allocations as $allocation) {
            if ($allocation->grant instanceof CreditGrant) {
                $source = $allocation->grant->source->value;
                $paid[$source] = ($paid[$source] ?? 0) + $allocation->credits;
            }
        }

        arsort($paid);

        return array_map(fn (string $source, int $credits): array => ['source' => $source, 'credits' => $credits], array_keys($paid), array_values($paid));
    }
}
