<?php

declare(strict_types=1);

namespace App\Services\Integrations\Credentials;

use App\Actions\Integrations\AlertAccountNeedsReconnect;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\OAuth\OAuthTokens;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Hand out a connected account's access token, renewing it first when it is about to run out.
 *
 * Renewal is locked per account, so two steps at once don't both use up a
 * one-time refresh token. A refresh the app refuses is remembered, so the
 * account asks to be reconnected instead of retrying forever.
 */
final readonly class CredentialTokens
{
    private const int EXPIRY_MARGIN_SECONDS = 120;

    public function __construct(
        private OAuthTokens $oauth,
        private AlertAccountNeedsReconnect $alert,
    ) {}

    /**
     * Get the account's access token or API key, and count it as used unless told not to.
     *
     * @throws ConnectorFailed
     */
    public function accessToken(ConnectorCredential $credential, bool $markUsed = true): string
    {
        if ($this->expiresSoon($credential)) {
            $credential = $this->refresh($credential);
        }

        $token = $credential->data['access_token'] ?? $credential->data['api_key'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new ConnectorFailed("\"{$credential->name}\" has no usable access token. Reconnect it in Apps.");
        }

        if ($markUsed) {
            $credential->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $token;
    }

    /**
     * Renew the account's tokens when they run out soon, or always when forced.
     *
     * A forced renewal rethrows a provider that is down or busy, so the background job can try again later.
     *
     * @throws ConnectorFailed
     */
    public function refresh(ConnectorCredential $credential, bool $force = false): ConnectorCredential
    {
        if (! $credential->canRefresh()) {
            return $credential->isExpired() ? throw $this->needsReconnect($credential) : $credential;
        }

        $result = Cache::lock("connector-credential-refresh:{$credential->id}", 30)->block(20, function () use ($credential, $force): ConnectorCredential {
            $current = $credential->fresh(['connector']) ?? $credential;

            if (! $force && ! $this->expiresSoon($current)) {
                return $current;
            }

            $refreshToken = $current->data['refresh_token'] ?? null;

            try {
                $body = $this->oauth->refresh($current->connector, is_string($refreshToken) ? $refreshToken : '');

                $current->update([
                    'data' => [...$current->data, ...$this->oauth->tokenData($body)],
                    'expires_at' => $this->oauth->expiresAt($body) ?? $current->expires_at,
                ]);

                return $current;
            } catch (ConnectorFailed) {
                $current->forceFill(['data' => [...$current->data, 'refresh_rejected_at' => now()->toIso8601String()]])->save();
                $this->alert->handle($current);
            } catch (Throwable $exception) {
                throw_if($force, $exception);
                report($exception);
            }

            return $current->isExpired() ? throw $this->needsReconnect($current) : $current;
        });

        return $result instanceof ConnectorCredential ? $result : $credential;
    }

    /** Determine whether the token runs out within the margin. */
    private function expiresSoon(ConnectorCredential $credential): bool
    {
        return $credential->expires_at !== null && $credential->expires_at->lte(now()->addSeconds(self::EXPIRY_MARGIN_SECONDS));
    }

    /** Make the error asking for the account to be reconnected. */
    private function needsReconnect(ConnectorCredential $credential): ConnectorFailed
    {
        return new ConnectorFailed("\"{$credential->name}\" needs to be reconnected in Apps.");
    }
}
