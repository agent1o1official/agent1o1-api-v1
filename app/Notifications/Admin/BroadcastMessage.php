<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Enums\Notifications\NotificationType;
use App\Models\Admin\BroadcastCampaign;
use App\Notifications\AppNotification;
use App\Services\Integrations\Nodes\Cast;

/** A campaign message: marketing goes out as product news, which people can switch off; service notices as messages from the team. */
final class BroadcastMessage extends AppNotification
{
    public function __construct(BroadcastCampaign $campaign)
    {
        parent::__construct(
            type: $campaign->getAttribute('category') === 'service' ? NotificationType::PlatformMessage : NotificationType::ProductNews,
            title: Cast::string($campaign->getAttribute('subject')),
            body: Cast::string($campaign->getAttribute('body')),
            data: array_filter(['campaign_id' => $campaign->id, 'action_url' => $campaign->getAttribute('action_url'), 'action_label' => $campaign->getAttribute('action_label')]),
        );
    }
}
