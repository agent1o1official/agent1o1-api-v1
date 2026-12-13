<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who wrote to an account: a member once linked, otherwise a customer known by what the service shares.
 *
 * @property ?CarbonImmutable $linked_at
 * @property-read ChannelAccount $account
 * @property-read ?User $user
 */
#[Fillable(['account_id', 'external_user_id', 'user_id', 'display_name', 'email', 'phone', 'linked_at'])]
class ChannelIdentity extends Model
{
    use HasUuids;

    /**
     * Get the account.
     *
     * @return BelongsTo<ChannelAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChannelAccount::class, 'account_id');
    }

    /**
     * Get the member it is linked to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Determine whether it is a linked member. */
    public function isLinked(): bool
    {
        return $this->user_id !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }
}
