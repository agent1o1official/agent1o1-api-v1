<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A security alert about the super admin panel, mailed to the fixed recipients; not queued, so it doesn't depend on the queue it may be warning about. */
final class SecurityAlert extends Notification
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $event,
        public readonly string $summary,
        public readonly array $context = [],
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Get the mail representation of the notification. */
    public function toMail(object $notifiable): MailMessage
    {
        $message = new MailMessage()->subject('[Super Admin] '.$this->summary)->line($this->summary)->line('Event: '.$this->event);

        foreach ($this->context as $key => $value) {
            $message->line($key.': '.(is_scalar($value) || $value === null ? (string) $value : (json_encode($value) ?: '')));
        }

        return $message;
    }
}
