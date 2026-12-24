<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invite someone, by email, to join a workspace. */
final class InvitedToWorkspace extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceName,
        public readonly string $inviterName,
        public readonly string $acceptUrl,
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
            ->subject("{$this->inviterName} invited you to {$this->workspaceName}")
            ->line("{$this->inviterName} invited you to join {$this->workspaceName} on ".config()->string('app.name').'.')
            ->action('Accept the invitation', $this->acceptUrl)
            ->line('The invitation expires in 7 days.');
    }
}
