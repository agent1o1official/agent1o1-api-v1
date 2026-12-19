<?php

declare(strict_types=1);

namespace App\Contracts\Ai;

use App\Data\Ai\ConnectedAiCredential;
use App\Exceptions\Ai\AiProviderConnectFailed;
use App\Models\Ai\AiProviderCredential;

/** One way to connect an AI provider in one click: OpenRouter's key exchange, or an OAuth sign-in. */
interface AiProviderConnector
{
    /** Determine whether it is switched on and set up. */
    public function isEnabled(): bool;

    /** Get the button label. */
    public function label(): string;

    /** Get the provider's sign-in page address. */
    public function authorizeUrl(string $state, string $codeChallenge, string $redirectUri): string;

    /**
     * Exchange the code the provider sent back for a key or tokens.
     *
     * @throws AiProviderConnectFailed
     */
    public function exchange(string $code, string $codeVerifier, string $redirectUri): ConnectedAiCredential;

    /**
     * Renew a connection's token.
     *
     * @throws AiProviderConnectFailed
     */
    public function refresh(AiProviderCredential $credential): ConnectedAiCredential;
}
