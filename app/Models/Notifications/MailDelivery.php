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
use Override;

/**
 * One notification email and whether it went, with the address masked: it says an email went, not who to.
 *
 * @property string $notification_id
 * @property ?string $workspace_id
 * @property ?string $user_id
 * @property string $event_key
 * @property string $recipient
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property ?string $error
 * @property ?CarbonImmutable $delivered_at
 */
#[Fillable(['notification_id', 'workspace_id', 'user_id', 'event_key', 'recipient', 'status', 'attempts', 'error', 'delivered_at'])]
class MailDelivery extends Model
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
        'attempts' => 1,
        'error' => null,
        'delivered_at' => null,
    ];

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
            'attempts' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }
}
