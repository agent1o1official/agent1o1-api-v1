<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use App\Data\Notifications\NotificationSelection;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\NotificationSeverity;
use App\Enums\Notifications\NotificationType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Notifications\DatabaseNotification;
use Stringable;

/**
 * A notification in someone's inbox; repeats of a grouped event fold into one, counted.
 *
 * @property ?CarbonImmutable $archived_at
 * @property CarbonImmutable $occurred_at
 * @property NotificationCategory $category
 * @property NotificationSeverity $severity
 * @property array<string, mixed> $data
 */
class InboxNotification extends DatabaseNotification
{
    use HasUuids;
    use MassPrunable;

    /** Get the kind of notification it is. */
    public function event(): ?NotificationType
    {
        return NotificationType::tryFrom($this->event_key);
    }

    /**
     * Keep only notifications that aren't archived.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inInbox(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Keep only notifications someone has to act on: the events that need action, and anything critical.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function needingAction(Builder $query): void
    {
        $query->where(fn (Builder $query): Builder => $query->whereIn('event_key', NotificationType::needingAction())->orWhere('severity', NotificationSeverity::Critical));
    }

    /**
     * Keep only the notifications someone chose.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function chosen(Builder $query, NotificationSelection $selection): void
    {
        $query
            ->unless($selection->all, fn (Builder $query): Builder => $query->whereKey($selection->ids))
            ->when($selection->category, fn (Builder $query, NotificationCategory $category): Builder => $query->where('category', $category))
            ->when($selection->workspaceId, fn (Builder $query, string $workspaceId): Builder => $query->where('workspace_id', $workspaceId))
            ->when($selection->accountOnly, fn (Builder $query): Builder => $query->whereNull('workspace_id'));
    }

    /**
     * Get the ones old enough to delete, read ones sooner than unread.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $query): Builder => $query->whereNotNull('read_at')->where('occurred_at', '<', now()->subDays(config()->integer('notifications.retention.read_days'))))
            ->orWhere('occurred_at', '<', now()->subDays(config()->integer('notifications.retention.unread_days'))));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|Stringable>
     */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'category' => NotificationCategory::class,
            'severity' => NotificationSeverity::class,
            'group_count' => 'integer',
            'occurred_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }
}
