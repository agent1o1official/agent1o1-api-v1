<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ClaimDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One trial taken, or refused, with the identity and card it was taken with.
 *
 * @property ClaimDecision $decision
 */
#[Fillable(['user_id', 'workspace_id', 'subscription_id', 'email_hash', 'oauth_hash', 'card_fingerprint', 'card_funding', 'decision', 'reason'])]
class TrialClaim extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decision' => ClaimDecision::class,
        ];
    }
}
