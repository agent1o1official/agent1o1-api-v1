<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Data\Notifications\NotificationGrouping;
use App\Enums\Notifications\NotificationSeverity;
use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use App\Services\Notifications\DeliveryGate;
use App\Services\Notifications\DigestChannel;
use App\Services\Notifications\InboxChannel;
use App\Services\Notifications\NotificationLinks;
use App\Services\Notifications\PreferenceResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\Headers;

/**
 * A notification a member gets in their inbox, by email, or both, as their settings say.
 *
 * Its type says everything but the wording; a subclass only words it. Email
 * carries a one-click unsubscribe unless the event is mandatory.
 */
abstract class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Tried more than once, so a send whose worker died or whose provider was briefly down is not lost. */
    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly NotificationType $type,
        public readonly string $title,
        public readonly ?string $body = null,
        public readonly array $data = [],
        public readonly ?string $workspaceId = null,
    ) {
        $this->afterCommit();
    }

    /**
     * Get the seconds to wait between attempts.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Get the channels the person's settings allow; someone who isn't a user only gets email.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return $this->type->definition()->defaultEmail ? ['mail'] : [];
        }

        $preference = resolve(PreferenceResolver::class)->resolve($notifiable, $this->type, $this->workspaceId);

        return array_values(array_filter([$preference->inApp ? InboxChannel::class : null, $preference->email ? ($preference->digest ? DigestChannel::class : 'mail') : null]));
    }

    /** Hold back an email that was already sent, or whose group was emailed within its window. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! in_array($channel, ['mail', DigestChannel::class], true) || resolve(DeliveryGate::class)->allows($this, 'mail:'.($notifiable instanceof User ? $notifiable->id : 'anonymous'));
    }

    /** Get a key that makes the notification send once per person, or null. */
    public function idempotencyKey(): ?string
    {
        return null;
    }

    /** Get the key repeats fold under, from the event's grouping, or null when it doesn't group. */
    public function groupKey(): ?string
    {
        $grouping = $this->type->definition()->grouping;

        if (! $grouping instanceof NotificationGrouping) {
            return null;
        }

        $scope = $this->workspaceId ?? 'account';
        $value = $grouping->by === null ? '' : ($this->data[$grouping->by] ?? null);

        return is_scalar($value) ? rtrim("{$this->type->value}:{$scope}:{$value}", ':') : null;
    }

    /** Get how urgent it is. */
    public function severity(): NotificationSeverity
    {
        return $this->type->definition()->severity;
    }

    /** Get the absolute link following it leads to. */
    public function actionUrl(): ?string
    {
        return NotificationLinks::absolute($this->type->actionPath($this->workspaceId, $this->data));
    }

    /**
     * Get what the inbox stores.
     *
     * @return array<string, mixed>
     */
    public function toInbox(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'type' => $this->type->value, 'title' => $this->title, 'body' => $this->body, 'data' => $this->data];
    }

    /** Get the email: the body's lines, the action, and why it was sent. */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->mailMessage($notifiable);

        foreach (preg_split('/\R/', $this->body ?? '') ?: [] as $line) {
            if (trim($line) !== '') {
                $mail->line($line);
            }
        }

        $url = $this->actionUrl();
        $label = $this->type->actionLabel($this->data);

        return $url !== null && $label !== null ? $mail->action($label, $url) : $mail;
    }

    /** Start the email with its subject, level, footer and unsubscribe header. */
    protected function mailMessage(object $notifiable): MailMessage
    {
        $definition = $this->type->definition();
        $settingsUrl = NotificationLinks::settings($this->workspaceId);
        $reason = $definition->mandatory
            ? 'This message is about your account, so it is always sent.'
            : "You're getting this because \"{$this->type->label()}\" email is on in your notification settings.";

        $unsubscribeUrl = $notifiable instanceof User && ! $definition->mandatory ? NotificationLinks::oneClickUnsubscribe($notifiable, $this->type, $this->workspaceId) : null;
        $links = array_filter([$settingsUrl === null ? null : "[Manage notification settings]({$settingsUrl})", $unsubscribeUrl === null ? null : "[Unsubscribe]({$unsubscribeUrl})"]);

        $mail = (new MailMessage)
            ->subject($this->title)
            ->level($definition->severity === NotificationSeverity::Critical ? 'error' : 'info')
            ->salutation(implode(' · ', [$reason, ...$links]));

        if ($unsubscribeUrl !== null) {
            $mail->withSymfonyMessage(fn (Email $message): Headers => $message->getHeaders()
                ->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>")
                ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click'));
        }

        return $mail;
    }
}
