<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Services\Notifications\DeliveryErrors;
use Illuminate\Database\Eloquent\Model;

/** Remove the URLs from delivery errors stored before they were scrubbed on the way in; safe to run again. */
final readonly class ScrubDeliveryErrors
{
    /** Scrub the stored errors and get how many rows changed. */
    public function handle(): int
    {
        return $this->scrub(new NotificationChannel, 'last_error') + $this->scrub(new NotificationDelivery, 'error');
    }

    /** Scrub one column, leaving each row's updated_at alone. */
    private function scrub(Model $model, string $column): int
    {
        $changed = 0;

        foreach ($model->newQuery()->where($column, 'like', '%http%')->lazyById() as $row) {
            $error = $row->getAttribute($column);

            if (! is_string($error)) {
                continue;
            }

            // The column holds 500 characters, and the placeholder can be longer than a short URL.
            $scrubbed = mb_substr(DeliveryErrors::scrub($error), 0, 500);

            if ($scrubbed !== $error) {
                $model->newQuery()->whereKey($row->getKey())->toBase()->update([$column => $scrubbed]);
                $changed++;
            }
        }

        return $changed;
    }
}
