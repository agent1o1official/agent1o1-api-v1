<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Ask a new email address to confirm it should become the account's sign-in. */
final class ConfirmEmailChange extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $confirmUrl,
        public readonly string $currentEmail,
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
        $app = config()->string('app.name');

        return (new MailMessage)
            ->subject('Confirm your new email address: '.$app)
            ->line('Your '.$app.' account, currently using '.$this->currentEmail.', has been asked to move to this address.')
            ->action('Confirm this address', $this->confirmUrl)
            ->line('The link expires in 60 minutes. Until you follow it, the account keeps its current address.')
            ->line('If you did not request this, ignore this email: nothing changes.');
    }
}
