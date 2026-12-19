<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's own link code, and the workspace their rewards go to.
 *
 * @property string $user_id
 * @property string $code
 * @property bool $is_active
 * @property ?string $reward_workspace_id
 * @property int $visits
 * @property-read User $user
 */
#[Fillable(['user_id', 'code', 'is_active', 'reward_workspace_id', 'visits'])]
class ReferralCode extends Model
{
    use HasUuids;

    /**
     * Get whose it is.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'visits' => 'integer'];
    }
}
