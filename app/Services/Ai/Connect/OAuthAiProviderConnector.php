<?php

declare(strict_types=1);

namespace App\Services\Ai\Connect;

use App\Contracts\Ai\AiProviderConnector;
use App\Data\Ai\ConnectedAiCredential;
use App\Enums\Ai\AiProviderAuthMethod;
use App\Exceptions\Ai\AiProviderConnectFailed;
use App\Models\Ai\AiProviderCredential;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Connect an AI provider with an OAuth 2 sign-in using PKCE; its access token is sent as the key and renewed before it runs out. */
final readonly class OAuthAiProviderConnector implements AiProviderConnector
{
    public function __construct(
        private string $provider,
        private AiProviderSettings $settings,
    ) {}

    /** Determine whether it is switched on and has an OAuth app. */
    public function isEnabled(): bool
    {
        return $this->settings->connectEnabled($this->provider) && $this->settings->connectClient($this->provider)['client_id'] !== null;
    }

    /** Get the button label. */
    public function label(): string
    {
        return config()->string("byok.providers.{$this->provider}.connect.label", 'Connect with '.$this->settings->label($this->provider));
    }

    /** Get the provider's sign-in page address. */
    public function authorizeUrl(string $state, string $codeChallenge, string $redirectUri): string
    {
        $scopes = config("byok.providers.{$this->provider}.connect.scopes");

        return config()->string("byok.providers.{$this->provider}.connect.authorize_url").'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->settings->connectClient($this->provider)['client_id'],
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', is_array($scopes) ? array_filter($scopes, is_string(...)) : []),
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /** Exchange the code for tokens. */
    public function exchange(string $code, string $codeVerifier, string $redirectUri): ConnectedAiCredential
    {
        return $this->credentialFrom($this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, 'code_verifier' => $codeVerifier]));
    }

    /** Renew the access token; a provider that sends no new refresh token keeps the old one. */
    public function refresh(AiProviderCredential $credential): ConnectedAiCredential
    {
        $refreshToken = $credential->refreshToken() ?? throw AiProviderConnectFailed::cannotRefresh($this->settings->label($this->provider));
        $renewed = $this->credentialFrom($this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]), refusedAsExpired: true);

        return $renewed->refreshToken !== null ? $renewed : new ConnectedAiCredential($renewed->apiKey, $renewed->authMethod, $refreshToken, $renewed->expiresAt);
    }

    /**
     * Call the token URL with the OAuth app.
     *
     * @param  array<string, string>  $params
     *
     * @throws AiProviderConnectFailed
     */
    private function tokenRequest(array $params): Response
    {
        ['client_id' => $clientId, 'client_secret' => $secret] = $this->settings->connectClient($this->provider);

        try {
            return Http::acceptJson()->asForm()->timeout(30)->connectTimeout(10)->post(config()->string("byok.providers.{$this->provider}.connect.token_url"), [
                ...$params,
                'client_id' => (string) $clientId,
                ...$secret !== null ? ['client_secret' => $secret] : [],
            ]);
        } catch (ConnectionException) {
            throw AiProviderConnectFailed::unreachable($this->settings->label($this->provider));
        }
    }

    /**
     * Read the tokens from the answer; a server error or rate limit can be retried, a refusal can't.
     *
     * @throws AiProviderConnectFailed
     */
    private function credentialFrom(Response $response, bool $refusedAsExpired = false): ConnectedAiCredential
    {
        $label = $this->settings->label($this->provider);
        $accessToken = $response->json('access_token');

        if ($response->failed() || ! is_string($accessToken) || trim($accessToken) === '') {
            Log::warning('AI provider OAuth token request failed.', ['provider' => $this->provider, 'status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);

            if ($response->serverError() || $response->status() === 429) {
                throw AiProviderConnectFailed::unreachable($label);
            }

            throw $refusedAsExpired ? AiProviderConnectFailed::cannotRefresh($label) : AiProviderConnectFailed::refused($label, $response->status());
        }

        $refreshToken = $response->json('refresh_token');
        $expiresIn = $response->json('expires_in');

        return new ConnectedAiCredential(trim($accessToken), AiProviderAuthMethod::OAuth, is_string($refreshToken) && $refreshToken !== '' ? $refreshToken : null, is_numeric($expiresIn) ? now()->addSeconds((int) $expiresIn) : null);
    }
}
