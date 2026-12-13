<?php

declare(strict_types=1);

namespace App\Models\Triggers;

use App\Enums\Triggers\SubscriptionStatus;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A registration made with a provider so it says when something changes: a mailbox watch, a repository hook.
 *
 * Shared by every trigger watching the same thing through the same account,
 * so provider calls grow with what is watched, not with the number of
 * triggers. Renewed before it expires; removed after a grace period once unused.
 *
 * @property ?string $secret
 * @property ?array<string, mixed> $meta
 * @property SubscriptionStatus $status
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $renew_at
 * @property ?CarbonImmutable $release_at
 * @property ?CarbonImmutable $last_ok_at
 */
#[Fillable(['workspace_id', 'credential_id', 'provider', 'resource_key', 'external_id', 'secret', 'meta', 'status', 'expires_at', 'renew_at', 'release_at', 'last_ok_at', 'last_error'])]
#[Hidden(['secret'])]
class ProviderWatch extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the account it was made with.
     *
     * @return BelongsTo<ConnectorCredential, $this>
     */
    public function credential(): BelongsTo
    {
        return $this->belongsTo(ConnectorCredential::class, 'credential_id');
    }

    /**
     * Get the subscriptions that use it.
     *
     * @return HasMany<TriggerSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TriggerSubscription::class, 'watch_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'meta' => 'array',
            'status' => SubscriptionStatus::class,
            'expires_at' => 'datetime',
            'renew_at' => 'datetime',
            'release_at' => 'datetime',
            'last_ok_at' => 'datetime',
        ];
    }
}
