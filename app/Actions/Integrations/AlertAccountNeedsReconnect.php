<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Notifications\SendNotification;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Notifications\Integrations\AccountNeedsReconnect;

/** Tell whoever can fix it that a connected account stopped working: only its owner for a personal one. */
final readonly class AlertAccountNeedsReconnect
{
    public function __construct(private SendNotification $sendNotification) {}

    /** Send the alert. */
    public function handle(ConnectorCredential $credential): void
    {
        $owner = User::query()->find($credential->created_by);
        $alert = new AccountNeedsReconnect($credential);

        if ($credential->scope === ConnectorCredentialScope::Personal) {
            $owner?->notify($alert);

            return;
        }

        $this->sendNotification->handle([...$credential->workspace->ownersAndAdmins(), $owner], $alert);
    }
}
