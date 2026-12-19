<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\AuditAction;
use App\Events\Integrations\AccountConnected;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/** Connect an app account with a key, token or login typed in; OAuth apps connect through StartOAuthConnection. */
final readonly class ConnectAccount
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Save the account, once every required field is filled.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ConnectorFailed
     */
    public function handle(Workspace $workspace, ?User $user, Connector $connector, string $name, array $data, ConnectorCredentialScope $scope, bool $makeDefault = false, ?CarbonImmutable $expiresAt = null): ConnectorCredential
    {
        if ($connector->isOAuth()) {
            throw new ConnectorFailed("{$connector->name} connects through OAuth: use the connect button instead.");
        }

        $missing = $connector->missingFields($data);

        if ($missing !== []) {
            throw new ConnectorFailed("{$connector->name} needs: ".implode(', ', $missing).'.');
        }

        $credential = ConnectorCredential::query()->create([
            'workspace_id' => $workspace->id,
            'connector_id' => $connector->id,
            'created_by' => $user?->id,
            'name' => $name,
            'scope' => $scope,
            'data' => $data,
            'expires_at' => $expiresAt,
        ]);

        if ($makeDefault) {
            $credential->markAsDefault();
        }

        $this->recordAuditEvent->handle($workspace, AuditAction::ConnectorCredentialCreated, $credential, ['connector' => $connector->key, 'name' => $name]);

        event(new AccountConnected($credential));

        return $credential;
    }
}
