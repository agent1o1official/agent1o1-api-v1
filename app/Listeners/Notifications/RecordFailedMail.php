<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Actions\Notifications\RecordMailDelivery;
use App\Enums\Notifications\DeliveryStatus;
use App\Models\Auth\User;
use App\Notifications\AppNotification;
use App\Services\Notifications\DeliveryGate;
use App\Services\Notifications\DigestChannel;
use Illuminate\Notifications\Events\NotificationFailed;
use Throwable;

/** Record each notification email that failed, with why, so the admin health page shows it. */
final readonly class RecordFailedMail
{
    /** Create a new listener instance. */
    public function __construct(private RecordMailDelivery $record, private DeliveryGate $gate) {}

    /** Handle the event; an error here is only reported, so the email's own failure is the one the queue sees. */
    public function handle(NotificationFailed $event): void
    {
        $notifiable = $event->notifiable;

        if (! in_array($event->channel, ['mail', DigestChannel::class], true) || ! is_object($notifiable)) {
            return;
        }

        $exception = $event->data['exception'] ?? null;

        if ($event->notification instanceof AppNotification) {
            $this->gate->release($event->notification, 'mail:'.($notifiable instanceof User ? $notifiable->id : 'anonymous'));
        }

        // An email held for the daily summary has not been sent, so only its claim is given back.
        if ($event->channel !== 'mail') {
            return;
        }

        try {
            $this->record->handle($notifiable, $event->notification, DeliveryStatus::Failed, $exception instanceof Throwable ? $exception->getMessage() : 'Sending failed.');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
