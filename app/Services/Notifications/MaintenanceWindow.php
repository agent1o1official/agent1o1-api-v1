<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Notifications\Announcement;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Find the published maintenance notice that makes the app read-only right now. */
final readonly class MaintenanceWindow
{
    /** Get the open window, checked at most every few seconds; a database problem never counts as maintenance. */
    public function open(): ?Announcement
    {
        try {
            $id = Cache::remember('maintenance.blocking_window', 10, fn (): mixed => Announcement::query()->where('type', 'maintenance')->where('blocks_writes', true)->whereNotNull('published_at')
                ->where('starts_at', '<=', now())->where('ends_at', '>', now())->value('id') ?? '');

            return is_string($id) && $id !== '' ? Announcement::query()->find($id) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Determine whether the app is read-only for maintenance. */
    public function isOpen(): bool
    {
        return $this->open() instanceof Announcement;
    }
}
