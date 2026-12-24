<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Exceptions\Ai\AiProviderConnectFailed;
use App\Models\Ai\AiProviderConnectState;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Connect\AiProviderConnectors;
use App\Services\Ai\Providers\AiKeyPermissions;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Support\Str;

/**
 * Start a one-click AI provider connection with PKCE.
 *
 * The provider sends the person back to the frontend with a code and this
 * state, which is kept only as a hash and works once, for a few minutes.
 */
final readonly class StartAiProviderConnect
{
    public function __construct(
        private AiProviderConnectors $connectors,
        private AiProviderSettings $settings,
        private AiKeyPermissions $permissions,
    ) {}

    /**
     * Get the provider's sign-in page and the scope the connection will be saved under.
     *
     * @return array{authorize_url: string, scope: string}
     *
     * @throws AiProviderConnectFailed
     */
    public function handle(Workspace $workspace, User $user, string $provider): array
    {
        $connector = $this->connectors->enabled($provider) ?? throw new AiProviderConnectFailed("One-click connect isn't available for {$this->settings->label($provider)}. Paste a key instead.");
        $scope = $this->permissions->connectScope($workspace, $user) ?? throw new AiProviderConnectFailed("You can't add AI provider keys in this workspace.");

        AiProviderConnectState::query()->where('expires_at', '<', now()->subHour())->delete();

        $state = Str::random(40);
        $codeVerifier = Str::random(64);
        $redirectUri = rtrim(config()->string('app.frontend_url'), '/').'/'.ltrim(config()->string('byok.connect.redirect_path'), '/');

        AiProviderConnectState::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'execution_provider' => $provider,
            'scope' => $scope,
            'state_hash' => hash('sha256', $state),
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $redirectUri,
            'expires_at' => now()->addMinutes(config()->integer('byok.connect.state_ttl_minutes', 10)),
        ]);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        return ['authorize_url' => $connector->authorizeUrl($state, $challenge, $redirectUri), 'scope' => $scope->value];
    }
}
