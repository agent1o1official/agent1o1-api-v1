<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use App\Enums\Notifications\DeliveryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One post of a notification to a channel, with its payload and outcome.
 *
 * @property DeliveryStatus $status
 * @property array<string, mixed> $payload
 * @property ?CarbonImmutable $delivered_at
 * @property-read NotificationChannel $channel
 */
#[Fillable(['workspace_id', 'notification_channel_id', 'event_key', 'status', 'payload', 'attempts', 'error', 'delivered_at'])]
class NotificationDelivery extends Model
{
    use HasUuids;
    use MassPrunable;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'attempts' => 0,
        'error' => null,
        'delivered_at' => null,
    ];

    /**
     * Get the channel.
     *
     * @return BelongsTo<NotificationChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class, 'notification_channel_id');
    }

    /**
     * Get the ones old enough to delete.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config()->integer('notifications.retention.delivery_days')));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'payload' => 'array',
            'attempts' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }
}
