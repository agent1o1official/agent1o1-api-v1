<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Exceptions\Ai\AiProviderConnectFailed;
use App\Models\Ai\AiProviderConnectState;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Services\Ai\Connect\AiProviderConnectors;
use App\Services\Ai\Providers\AiKeyPermissions;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Validation\ValidationException;

/**
 * Finish a one-click AI provider connection and save it as the default key of its kind.
 *
 * Only the person who started it can finish it, the state works once, and they
 * must still be allowed to add keys of that scope.
 */
final readonly class CompleteAiProviderConnect
{
    public function __construct(
        private AiProviderConnectors $connectors,
        private AiProviderSettings $settings,
        private AiKeyPermissions $permissions,
        private StoreAiProviderKey $storeAiProviderKey,
    ) {}

    /**
     * Exchange the code and save the connection.
     *
     * @throws AiProviderConnectFailed
     * @throws ValidationException when the provider refuses the new key
     */
    public function handle(User $user, string $state, string $code): AiProviderCredential
    {
        $pending = AiProviderConnectState::query()->where('state_hash', hash('sha256', $state))->first();

        if ($pending === null || $pending->expires_at->isPast() || $code === '' || AiProviderConnectState::query()->whereKey($pending->id)->delete() === 0) {
            throw new AiProviderConnectFailed('This connection link has expired. Start connecting again.');
        }

        if ($pending->user_id !== $user->id) {
            throw new AiProviderConnectFailed('This connection was started from a different account. Sign in as that account, or start again.');
        }

        if (! $this->permissions->mayManage($pending->workspace, $user, $pending->scope)) {
            throw new AiProviderConnectFailed("You can't add AI provider keys in this workspace any more.");
        }

        $connector = $this->connectors->enabled($pending->execution_provider) ?? throw new AiProviderConnectFailed("One-click connect isn't available for {$this->settings->label($pending->execution_provider)} any more.");
        $connected = $connector->exchange($code, $pending->code_verifier, $pending->redirect_uri);

        return $this->storeAiProviderKey->handle($pending->workspace, $user, $pending->execution_provider, $pending->scope, $connected, makeDefault: true)['credential'];
    }
}
