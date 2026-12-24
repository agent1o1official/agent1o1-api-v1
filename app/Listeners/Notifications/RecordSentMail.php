<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Actions\Notifications\RecordMailDelivery;
use App\Enums\Notifications\DeliveryStatus;
use Illuminate\Notifications\Events\NotificationSent;
use Throwable;

/** Record each notification email that went, so the admin health page counts emails too. */
final readonly class RecordSentMail
{
    /** Create a new listener instance. */
    public function __construct(private RecordMailDelivery $record) {}

    /** Handle the event; an error here is only reported, since throwing would retry the job and send the email again. */
    public function handle(NotificationSent $event): void
    {
        $notifiable = $event->notifiable;

        if ($event->channel !== 'mail' || ! is_object($notifiable)) {
            return;
        }

        try {
            $this->record->handle($notifiable, $event->notification, DeliveryStatus::Delivered);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
