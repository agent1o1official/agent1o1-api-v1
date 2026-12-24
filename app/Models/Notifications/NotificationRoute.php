<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\NotificationSeverity;
use App\Enums\Notifications\NotificationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rule sending a workspace's notifications to a channel: one event, one category, or everything, from a severity up.
 *
 * @property ?NotificationType $event_key
 * @property ?NotificationCategory $category
 * @property ?NotificationSeverity $min_severity
 * @property-read ?NotificationChannel $channel
 */
#[Fillable(['workspace_id', 'notification_channel_id', 'created_by', 'event_key', 'category', 'min_severity'])]
class NotificationRoute extends Model
{
    use HasUuids;

    /**
     * Get the channel.
     *
     * @return BelongsTo<NotificationChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class, 'notification_channel_id');
    }

    /** Determine whether the rule lets a notification of this severity through. */
    public function allowsSeverity(NotificationSeverity $severity): bool
    {
        return $this->min_severity === null || $severity->rank() >= $this->min_severity->rank();
    }

    /**
     * Keep only rules that cover an event: for it, its category, or everything.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function covering(Builder $query, NotificationType $event): void
    {
        $query->where(fn (Builder $query): Builder => $query->where('event_key', $event->value)
            ->orWhere(fn (Builder $query): Builder => $query->whereNull('event_key')->where('category', $event->definition()->category))
            ->orWhere(fn (Builder $query): Builder => $query->whereNull('event_key')->whereNull('category')));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_key' => NotificationType::class,
            'category' => NotificationCategory::class,
            'min_severity' => NotificationSeverity::class,
        ];
    }
}
