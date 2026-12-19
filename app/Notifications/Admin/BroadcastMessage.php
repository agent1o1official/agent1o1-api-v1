<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Enums\Notifications\NotificationType;
use App\Models\Admin\BroadcastCampaign;
use App\Notifications\AppNotification;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Override;

/** A campaign message: marketing goes out as product news, which people can switch off; service notices as messages from the team. Its body is Markdown. */
final class BroadcastMessage extends AppNotification
{
    /**
     * Create a new notification instance.
     */
    public function __construct(BroadcastCampaign $campaign)
    {
        parent::__construct(
            type: $campaign->getAttribute('category') === 'service' ? NotificationType::PlatformMessage : NotificationType::ProductNews,
            title: Cast::string($campaign->getAttribute('subject')),
            body: Cast::string($campaign->getAttribute('body')),
            data: array_filter(['campaign_id' => $campaign->id, 'action_url' => $campaign->getAttribute('action_url'), 'action_label' => $campaign->getAttribute('action_label')]),
        );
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
