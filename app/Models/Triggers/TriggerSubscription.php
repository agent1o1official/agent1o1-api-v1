<?php

declare(strict_types=1);

namespace App\Models\Triggers;

use App\Enums\Triggers\SubscriptionStatus;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A trigger's instant delivery: which provider events reach it (its routing key) and whether they are arriving.
 *
 * The trigger's poll stays in place as the fallback while push is down.
 *
 * @property SubscriptionStatus $status
 * @property ?array<string, mixed> $cursor
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $last_event_at
 * @property ?CarbonImmutable $last_ok_at
 * @property-read Trigger $trigger
 * @property-read ?ProviderWatch $watch
 */
#[Fillable(['workspace_id', 'trigger_id', 'watch_id', 'provider', 'mechanism', 'routing_key', 'status', 'external_id', 'cursor', 'expires_at', 'last_event_at', 'last_ok_at', 'last_error'])]
class TriggerSubscription extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'mechanism' => 'push',
        'status' => 'pending',
    ];

    /**
     * Get the trigger events are routed to.
     *
     * @return BelongsTo<Trigger, $this>
     */
    public function trigger(): BelongsTo
    {
        return $this->belongsTo(Trigger::class);
    }

    /**
     * Get the shared provider watch behind it.
     *
     * @return BelongsTo<ProviderWatch, $this>
     */
    public function watch(): BelongsTo
    {
        return $this->belongsTo(ProviderWatch::class, 'watch_id');
    }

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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'cursor' => 'array',
            'expires_at' => 'datetime',
            'last_event_at' => 'datetime',
            'last_ok_at' => 'datetime',
        ];
    }
}
