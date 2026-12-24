<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Models\Billing\UsagePeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The billing period a workspace is in: when its allowance resets, and how much was used so far.
 *
 * @mixin UsagePeriod
 */
final class UsagePeriodResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'credits_used' => $this->credits_used,
            'credits_limit' => $this->credits_limit,
            'overage_credits_used' => $this->overage_credits_used,
        ];
    }
}
