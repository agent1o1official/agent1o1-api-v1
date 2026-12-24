<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email the code that confirms a sensitive change for someone without a password; never kept in the inbox. */
final class ConfirmationCode extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $code)
    {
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
            ->subject('Your confirmation code: '.$app)
            ->line('Enter this code to confirm the change to your '.$app.' account:')
            ->line($this->code)
            ->line('It works once and expires in 10 minutes.')
            ->line('If you did not ask for it, someone may be signed in to your account. Sign out of all sessions.');
    }
}
