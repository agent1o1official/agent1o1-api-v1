<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Enums\Notifications\NotificationType;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Auth\User;
use App\Notifications\AppNotification;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Notifications\InboxChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Override;

/**
 * A campaign message: marketing goes out as product news, which people can switch off; service notices as messages from the team. Its body is Markdown.
 *
 * It goes only by the campaign's channel; marketing skips people who opted out of it, and email skips addresses not yet verified.
 */
final class BroadcastMessage extends AppNotification
{
    private readonly string $channel;

    private readonly bool $marketing;

    private readonly ?string $summary;

    /**
     * Create a new notification instance.
     */
    public function __construct(BroadcastCampaign $campaign)
    {
        $this->channel = $campaign->channel;
        $this->marketing = $campaign->getAttribute('category') !== 'service';
        $this->summary = $campaign->notification_summary;

        parent::__construct(
            type: $campaign->getAttribute('category') === 'service' ? NotificationType::PlatformMessage : NotificationType::ProductNews,
            title: Cast::string($campaign->getAttribute('subject')),
            body: Cast::string($campaign->getAttribute('body')),
            data: array_filter(['campaign_id' => $campaign->id, 'action_url' => $campaign->getAttribute('action_url'), 'action_label' => $campaign->getAttribute('action_label')]),
        );
    }

    /**
     * Get the channels the campaign and the person's settings both allow.
     *
     * @return list<string>
     */
    #[Override]
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User && $this->marketing && $notifiable->marketing_opted_out_at !== null) {
            return [];
        }

        $emailVerified = ! $notifiable instanceof User || $notifiable->email_verified_at !== null;

        return array_values(array_filter(parent::via($notifiable), fn (string $channel): bool => $channel === InboxChannel::class
            ? $this->channel !== 'email'
            : $this->channel !== 'in_app' && $emailVerified));
    }

    /**
     * Get what the inbox stores: the short summary when the campaign has one.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toInbox(object $notifiable): array
    {
        return [...parent::toInbox($notifiable), 'body' => $this->summary ?? $this->body];
    }

    /** Write the email from the campaign's Markdown, in the branded layout with its footer; raw HTML and unsafe links are dropped. */
    #[Override]
    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->mailMessage($notifiable)->line(new HtmlString(Str::markdown($this->body ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false])));
        $url = $this->actionUrl();
        $label = $this->type->actionLabel($this->data);

        return $url !== null && $label !== null ? $mail->action($label, $url) : $mail;
    }
}
