<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tell owners and admins a workspace has used a share of its monthly credits. */
final class CreditsRunningLow extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceName,
        public readonly int $percent,
        public readonly string $billingUrl,
    ) {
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
        return (new MailMessage)
            ->subject("{$this->workspaceName} has used {$this->percent}% of its credits")
            ->line("{$this->workspaceName} has used {$this->percent}% of this month's credits.")
            ->action('Review billing', $this->billingUrl)
            ->line('Buy a credit pack, turn on overage or upgrade to keep things running.');
    }
}
