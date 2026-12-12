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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Connect OpenRouter in one click: its PKCE flow hands back a real API key, which never expires. */
final readonly class OpenRouterConnector implements AiProviderConnector
{
    public function __construct(
        private AiProviderSettings $settings,
    ) {}

    /** Determine whether it is switched on. */
    public function isEnabled(): bool
    {
        return $this->settings->connectEnabled('openrouter');
    }

    /** Get the button label. */
    public function label(): string
    {
        return config()->string('byok.providers.openrouter.connect.label', 'Connect with OpenRouter');
    }

    /** Get OpenRouter's sign-in page address. */
    public function authorizeUrl(string $state, string $codeChallenge, string $redirectUri): string
    {
        return config()->string('byok.providers.openrouter.connect.authorize_url').'?'.http_build_query([
            'callback_url' => $redirectUri,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
            'key_label' => config()->string('byok.providers.openrouter.connect.key_label', config()->string('app.name')),
        ]);
    }

    /** Exchange the code for an API key. */
    public function exchange(string $code, string $codeVerifier, string $redirectUri): ConnectedAiCredential
    {
        try {
            $response = Http::acceptJson()->asJson()->timeout(30)->connectTimeout(10)->post(config()->string('byok.providers.openrouter.connect.exchange_url'), [
                'code' => $code,
                'code_verifier' => $codeVerifier,
                'code_challenge_method' => 'S256',
            ]);
        } catch (ConnectionException) {
            throw AiProviderConnectFailed::unreachable('OpenRouter');
        }

        $key = $response->json('key');

        if ($response->failed() || ! is_string($key) || trim($key) === '') {
            Log::warning('OpenRouter key exchange failed.', ['status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);

            throw AiProviderConnectFailed::refused('OpenRouter', $response->status());
        }

        return new ConnectedAiCredential(trim($key), AiProviderAuthMethod::ApiKey);
    }

    /** Fail: an OpenRouter key never needs renewing. */
    public function refresh(AiProviderCredential $credential): ConnectedAiCredential
    {
        throw AiProviderConnectFailed::cannotRefresh('OpenRouter');
    }
}
