<?php

declare(strict_types=1);

namespace App\Notifications\Ai;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Notifications\NotificationType;
use App\Models\Ai\AiProviderCredential;
use App\Notifications\AppNotification;

/** Tell the people who rely on an AI provider key that the provider refused it, or a connection couldn't be renewed. */
final class AiProviderKeyStoppedWorking extends AppNotification
{
    public function __construct(AiProviderCredential $credential, string $label)
    {
        $whose = $credential->scope === ConnectorCredentialScope::Personal ? 'Your personal' : "The workspace's";
        $name = $credential->name !== null ? " \"{$credential->name}\"" : '';
        $meanwhile = "Until then, AI calls that relied on it use the platform's key (and credits) where the workspace allows it, or stop.";

        parent::__construct(
            type: NotificationType::AiProviderCredentialInvalid,
            title: $credential->isOAuth() ? "{$label} connection{$name} stopped working" : "{$label} key{$name} stopped working",
            body: $credential->isOAuth()
                ? "{$whose} {$label} connection expired and couldn't be renewed. Reconnect it in Settings → AI Providers. {$meanwhile}"
                : "{$whose} {$label} key ({$credential->key_hint}) was rejected by {$label}. Replace it in Settings → AI Providers. {$meanwhile}",
            data: ['ai_provider_credential_id' => $credential->id, 'execution_provider' => $credential->execution_provider],
            workspaceId: $credential->workspace_id,
        );
    }
}
