<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Notifications\SendNotification;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\AiProviderCredential;
use App\Notifications\Ai\AiProviderKeyStoppedWorking;
use App\Services\Ai\Providers\AiProviderSettings;

/** Tell whoever relies on a key that it stopped working: its owner for a personal key, owners, admins and its owner for a team key. */
final readonly class AlertAiProviderKeyStoppedWorking
{
    public function __construct(
        private SendNotification $sendNotification,
        private AiProviderSettings $settings,
    ) {}

    /** Send the alert. */
    public function handle(AiProviderCredential $credential): void
    {
        $recipients = $credential->scope === ConnectorCredentialScope::Personal
            ? [$credential->creator]
            : [...$credential->workspace->ownersAndAdmins(), $credential->creator];

        $this->sendNotification->handle($recipients, new AiProviderKeyStoppedWorking($credential, $this->settings->label($credential->execution_provider)));
    }
}
