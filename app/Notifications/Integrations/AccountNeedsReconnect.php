<?php

declare(strict_types=1);

namespace App\Notifications\Integrations;

use App\Enums\Notifications\NotificationType;
use App\Models\Integrations\ConnectorCredential;
use App\Notifications\AppNotification;

/** Tell the people who can fix it that a connected account stopped working. */
final class AccountNeedsReconnect extends AppNotification
{
    public function __construct(ConnectorCredential $credential)
    {
        parent::__construct(
            type: NotificationType::AccountNeedsReconnect,
            title: "\"{$credential->name}\" needs to be reconnected",
            body: "{$credential->connector->name} no longer accepts this account. Reconnect it to keep everything that uses it running.",
            data: ['connector_credential_id' => $credential->id, 'connector_key' => $credential->connector->key],
            workspaceId: $credential->workspace_id,
        );
    }
}
