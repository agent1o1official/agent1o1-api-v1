<?php

declare(strict_types=1);

namespace App\Services\Ai\Connect;

use App\Enums\Ai\AiProviderCredentialStatus;
use App\Exceptions\Ai\AiProviderConnectFailed;
use App\Models\Ai\AiProviderCredential;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Renew the token of a one-click AI provider connection before it runs out.
 *
 * Locked per connection, so two calls at once don't both spend a one-time
 * refresh token. A refusal marks the connection as needing a reconnect; an
 * unreachable provider leaves it as it is, to try again.
 */
final readonly class AiProviderTokenRefresher
{
    public function __construct(
        private AiProviderConnectors $connectors,
    ) {}

    /** Renew the token when it runs out soon, and tell whether the connection works. */
    public function refresh(AiProviderCredential $credential): bool
    {
        if (! $credential->isOAuth()) {
            return true;
        }

        try {
            $renewed = Cache::lock("ai-provider-credential:{$credential->id}:refresh", 30)->block(30, fn (): bool => $this->renew($credential));
        } catch (LockTimeoutException) {
            return false;
        }

        return $renewed === true;
    }

    /** Renew it, unless another worker just did. */
    private function renew(AiProviderCredential $credential): bool
    {
        $credential->refresh();

        if ($credential->isValid() && ! $credential->tokenExpiresWithin(config()->integer('byok.connect.refresh_before_seconds', 900))) {
            return true;
        }

        try {
            $connected = $this->connectors->for($credential->execution_provider)?->refresh($credential)
                ?? throw AiProviderConnectFailed::cannotRefresh($credential->execution_provider);
        } catch (AiProviderConnectFailed $exception) {
            if (! $exception->retryable) {
                $credential->forceFill([
                    'validation_status' => AiProviderCredentialStatus::Invalid,
                    'validation_message' => Str::limit($exception->getMessage(), 497),
                    'last_validated_at' => now(),
                ])->save();
            }

            return false;
        }

        $credential->forceFill([
            'data' => $connected->data(),
            'token_expires_at' => $connected->expiresAt,
            'key_hint' => AiProviderCredential::hintFor($connected->apiKey),
            'validation_status' => AiProviderCredentialStatus::Valid,
            'validation_message' => 'Connection renewed.',
            'last_validated_at' => now(),
        ])->save();

        return true;
    }
}
