<?php

declare(strict_types=1);

namespace App\Notifications\Workspaces;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** Invite someone, by email, to join a workspace. */
final class InvitedToWorkspace extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceName,
        public readonly string $inviterName,
        public readonly string $acceptUrl,
        public readonly ?string $note = null,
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
        $mail = (new MailMessage)
            ->subject("{$this->inviterName} invited you to {$this->workspaceName}")
            ->line("{$this->inviterName} invited you to join {$this->workspaceName} on ".config()->string('app.name').'.');

        // The note is a stranger's text to whoever gets it, so it is shown as written: no Markdown, HTML or hidden links.
        if ($this->note !== null) {
            $mail->line(new HtmlString('<blockquote>'.nl2br(e($this->note)).'</blockquote>'));
        }

        return $mail
            ->action('Accept the invitation', $this->acceptUrl)
            ->line('The invitation expires in 7 days.');
    }
}
