<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\OAuthConnectorState;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Str;

/**
 * Start connecting an app account through OAuth.
 *
 * The app sends the person back to the frontend's redirect URI with a code and
 * this state, which is kept only as a hash and works once, for ten minutes.
 */
final readonly class StartOAuthConnection
{
    /**
     * Get the app's sign-in page address, and the state.
     *
     * @return array{authorize_url: string, state: string}
     *
     * @throws ConnectorFailed
     */
    public function handle(Workspace $workspace, User $user, Connector $connector, string $name, string $redirectUri, ConnectorCredentialScope $scope, ?ConnectorCredential $reconnecting = null): array
    {
        if (! $connector->isOAuth() || $connector->oauth === null) {
            throw new ConnectorFailed("{$connector->name} doesn't connect through OAuth.");
        }

        $clientId = $connector->oauthClient('client_id');

        if ($clientId === null || ! $connector->isConfigured()) {
            throw new ConnectorFailed("{$connector->name} can't be connected on this server yet.");
        }

        $state = Str::random(40);

        OAuthConnectorState::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'connector_id' => $connector->id,
            'connector_credential_id' => $reconnecting?->id,
            'state_hash' => hash('sha256', $state),
            'name' => $reconnecting->name ?? $name,
            'scope' => $reconnecting->scope ?? $scope,
            'redirect_uri' => $redirectUri,
            'expires_at' => now()->addMinutes(10),
        ]);

        $scopes = $connector->oauth['scopes'] ?? [];

        return [
            'authorize_url' => $connector->oauth['authorize_url'].'?'.http_build_query([
                ...$connector->oauth['authorize_params'] ?? [],
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                ...$scopes === [] ? [] : ['scope' => implode($connector->oauth['scope_separator'] ?? ' ', $scopes)],
                'state' => $state,
                'response_type' => 'code',
            ]),
            'state' => $state,
        ];
    }
}
