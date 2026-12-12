<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\ConnectorCredential;

/** Rename a connected account, or replace its typed-in key or login. */
final readonly class UpdateConnectedAccount
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Save the changes; new data must still fill every required field.
     *
     * @param  ?array<string, mixed>  $data
     *
     * @throws ConnectorFailed
     */
    public function handle(ConnectorCredential $credential, ?string $name, ?array $data): ConnectorCredential
    {
        if ($data !== null) {
            $missing = $credential->connector->missingFields($data);

            if ($credential->connector->isOAuth() || $missing !== []) {
                throw new ConnectorFailed($credential->connector->isOAuth() ? 'Reconnect an OAuth account instead of editing its tokens.' : "{$credential->connector->name} needs: ".implode(', ', $missing).'.');
            }
        }

        $credential->update(array_filter(['name' => $name, 'data' => $data], fn (mixed $value): bool => $value !== null));

        $this->recordAuditEvent->handle($credential->workspace, AuditAction::ConnectorCredentialUpdated, $credential, ['fields' => array_keys(array_filter(['name' => $name, 'data' => $data]))]);

        return $credential;
    }
}
