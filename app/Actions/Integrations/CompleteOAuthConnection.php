<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Integrations\AccountCheck;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Events\Integrations\AccountConnected;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\OAuthConnectorState;
use App\Services\Integrations\OAuth\OAuthTokens;

/**
 * Finish an OAuth connection with the code the app sent back.
 *
 * Only the person who started it can finish it, the state works once, and
 * they must still be allowed to connect apps in the workspace.
 */
final readonly class CompleteOAuthConnection
{
    public function __construct(
        private OAuthTokens $oauth,
        private RecordAuditEvent $recordAuditEvent,
        private TestConnectedAccount $testConnectedAccount,
    ) {}

    /**
     * Exchange the code and save the account, or renew the one being reconnected.
     *
     * @throws ConnectorFailed
     */
    public function handle(User $user, string $state, string $code): ConnectorCredential
    {
        $pending = OAuthConnectorState::query()->where('state_hash', hash('sha256', $state))->first();

        if ($pending === null || $pending->expires_at->isPast() || OAuthConnectorState::query()->whereKey($pending->id)->delete() === 0) {
            throw new ConnectorFailed('This connection link has expired. Please start connecting again.');
        }

        if ($pending->user_id !== $user->id) {
            throw new ConnectorFailed('This connection was started from a different account. Sign in as that account, or start again.');
        }

        if (! $pending->workspace->allows($user, Permission::ConnectorManage)) {
            throw new ConnectorFailed("You can't connect apps in this workspace any more. Ask an admin.");
        }

        $body = $this->oauth->exchange($pending->connector, $code, $pending->redirect_uri);
        $data = $this->oauth->tokenData($body);

        $reconnecting = $pending->connector_credential_id === null ? null : ConnectorCredential::query()
            ->where('workspace_id', $pending->workspace_id)
            ->where('connector_id', $pending->connector_id)
            ->find($pending->connector_credential_id);

        if ($reconnecting !== null) {
            $previousRefresh = $reconnecting->data['refresh_token'] ?? null;
            $keepsPreviousRefresh = ! isset($data['refresh_token']) && is_string($previousRefresh) && ! isset($reconnecting->data['refresh_rejected_at']);

            $reconnecting->update([
                'data' => [...$data, ...($keepsPreviousRefresh ? ['refresh_token' => $previousRefresh] : [])],
                'expires_at' => $this->oauth->expiresAt($body),
            ]);

            $this->learnAccount($reconnecting);

            return $reconnecting;
        }

        $credential = ConnectorCredential::query()->create([
            'workspace_id' => $pending->workspace_id,
            'connector_id' => $pending->connector_id,
            'created_by' => $user->id,
            'name' => $pending->name,
            'scope' => $pending->scope,
            'data' => $data,
            'expires_at' => $this->oauth->expiresAt($body),
        ]);

        $this->recordAuditEvent->handle($pending->workspace, AuditAction::ConnectorCredentialCreated, $credential, ['connector' => $pending->connector->key, 'name' => $credential->name]);

        event(new AccountConnected($credential));

        $this->learnAccount($credential);

        return $credential;
    }

    /**
     * Check the account to learn whose it is, so it can be told apart from the workspace's others.
     *
     * The connection has already worked, so a failing check never undoes it.
     */
    private function learnAccount(ConnectorCredential $credential): void
    {
        rescue(fn (): AccountCheck => $this->testConnectedAccount->handle($credential));
    }
}
