<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Enums\Ai\AiProviderAuthMethod;
use Carbon\CarbonImmutable;

/** A key, or the tokens of a one-click connection, ready to be stored. */
final readonly class ConnectedAiCredential
{
    public function __construct(
        public string $apiKey,
        public AiProviderAuthMethod $authMethod,
        public ?string $refreshToken = null,
        public ?CarbonImmutable $expiresAt = null,
    ) {}

    /** Make one from a pasted key. */
    public static function pasted(string $apiKey): self
    {
        return new self(trim($apiKey), AiProviderAuthMethod::ApiKey);
    }

    /**
     * Get what is stored, encrypted.
     *
     * @return array<string, string>
     */
    public function data(): array
    {
        return array_filter(['api_key' => $this->apiKey, 'refresh_token' => $this->refreshToken ?? ''], fn (string $value): bool => $value !== '');
    }
}
