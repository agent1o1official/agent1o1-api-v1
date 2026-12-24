<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use App\Models\Notifications\NotificationDigestItem;
use App\Notifications\Notifications\DailySummary;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Send each person the emails held back for them as one, and clear what was sent. */
final readonly class SendDailySummaries
{
    /** Send the summaries and get how many went out. */
    public function handle(): int
    {
        $sent = 0;

        User::query()->whereIn('id', NotificationDigestItem::query()->select('user_id'))->chunkById(200, function (Collection $users) use (&$sent): void {
            /** @var Collection<int, User> $users */
            foreach ($users as $user) {
                try {
                    $sent += $this->sendTo($user) ? 1 : 0;
                } catch (Throwable $e) {
                    // One person's failed push must not hold back everyone after them.
                    report($e);
                }
            }
        });

        return $sent;
    }

    /** Claim, queue and delete one person's items together, so a failed push keeps them for the next run. */
    private function sendTo(User $user): bool
    {
        return DB::transaction(function () use ($user): bool {
            $items = NotificationDigestItem::query()->where('user_id', $user->id)->oldest()->lockForUpdate()->get();

            if ($items->isEmpty()) {
                return false;
            }

            NotificationDigestItem::query()->whereKey($items->modelKeys())->delete();

            // Marketing held back before someone opted out of it is dropped, not sent.
            if ($user->marketing_opted_out_at !== null) {
                $items = $items->reject(fn (NotificationDigestItem $item): bool => $item->event_key === NotificationType::ProductNews->value);

                if ($items->isEmpty()) {
                    return false;
                }
            }

            $most = config()->integer('notifications.digest.max_items');
            $shown = $items->take($most)->map(fn (NotificationDigestItem $item): array => ['title' => $item->title, 'body' => $item->body, 'action_url' => $item->action_url]);
            $user->notify(new DailySummary(array_values($shown->all()), max(0, $items->count() - $most)));

            return true;
        });
    }
}
