<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Enums\Auth\AuthEvent;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tell an account owner that something security-related happened to their account. */
final class SecurityAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly CarbonImmutable $occurredAt;

    public function __construct(
        public readonly AuthEvent $event,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
    ) {
        $this->occurredAt = CarbonImmutable::now();
        $this->afterCommit();
    }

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
        $app = config()->string('app.name');

        $mail = (new MailMessage)
            ->subject($this->event->label().' - '.$app)
            ->greeting('Security alert')
            ->line($this->event->label().' on your '.$app.' account.')
            ->line('When: '.$this->occurredAt->toDayDateTimeString().' UTC');

        if ($this->ipAddress !== null) {
            $mail->line('IP address: '.$this->ipAddress);
        }

        if ($this->userAgent !== null) {
            $mail->line('Device: '.$this->userAgent);
        }

        return $mail
            ->line($this->event->remediation())
            ->action('Review your sessions', config()->string('app.frontend_url').'/settings/security');
    }
}
