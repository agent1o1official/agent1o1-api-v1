<?php

declare(strict_types=1);

namespace App\Notifications\Notifications;

use App\Services\Notifications\NotificationLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** The daily summary: every email someone asked to get in one go. */
final class DailySummary extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{title: string, body: ?string, action_url: ?string}>  $items
     */
    public function __construct(
        public readonly array $items,
        public readonly int $omitted = 0,
    ) {
        $this->afterCommit();
    }

    /**
     * Get the channels.
     *
     * @return list<string>
     */
    public function via(): array
    {
        return ['mail'];
    }

    /** Get the email: a line for each notification, with its link. */
    public function toMail(): MailMessage
    {
        $count = count($this->items) + $this->omitted;
        $mail = (new MailMessage)->subject("Your daily summary: {$count} ".Str::plural('notification', $count))->greeting("Here's what happened since your last summary");

        foreach ($this->items as $item) {
            $body = $item['body'] === null ? '' : ': '.Str::limit(Str::squish($item['body']), 300);
            $link = $item['action_url'] === null ? '' : " [Open]({$item['action_url']})";

            $mail->line("**{$item['title']}**{$body}{$link}");
        }

        if ($this->omitted > 0) {
            $mail->line("And {$this->omitted} more in the app.");
        }

        $settingsUrl = NotificationLinks::settings(null);

        return $mail->salutation('You get this because you chose a daily summary.'.($settingsUrl === null ? '' : " [Manage notification settings]({$settingsUrl})"));
    }
}
