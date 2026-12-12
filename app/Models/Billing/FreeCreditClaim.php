<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ClaimDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One owner's claim to a workspace's free credits, and what the abuse checks decided.
 *
 * @property ClaimDecision $decision
 */
#[Fillable(['user_id', 'workspace_id', 'email_hash', 'oauth_hash', 'network_hash', 'decision', 'reason'])]
class FreeCreditClaim extends Model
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
