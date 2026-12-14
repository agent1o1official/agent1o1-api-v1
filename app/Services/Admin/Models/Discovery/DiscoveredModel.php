<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\ProviderModelKind;

/**
 * One model as a provider listed it, normalized. Values the provider does
 * not report are null: nothing here is guessed.
 */
final readonly class DiscoveredModel
{
    /**
     * @param  list<string>|null  $inputModalities
     * @param  list<string>|null  $outputModalities
     * @param  array{tool_use?: bool, vision?: bool, reasoning?: bool, structured_output?: bool}|null  $capabilities
     * @param  array{input: float|null, output: float|null, cache_read: float|null, cache_write: float|null}|null  $pricing  US dollars per million tokens
     * @param  array<string, mixed>  $raw  The provider's own payload, trimmed
     */
    public function __construct(
        public string $provider,
        public string $modelId,
        public ?string $displayName,
        public ?string $brand,
        public ProviderModelKind $kind,
        public ?int $contextWindow = null,
        public ?int $maxOutputTokens = null,
        public ?array $inputModalities = null,
        public ?array $outputModalities = null,
        public ?array $capabilities = null,
        public ?array $pricing = null,
        public bool $isFree = false,
        public array $raw = [],
    ) {}

    /**
     * Changes whenever anything but the raw payload changes, so a sync only
     * writes the rows that did.
     */
    public function fingerprint(): string
    {
        return hash('sha1', (string) json_encode([
            $this->provider,
            $this->modelId,
            $this->displayName,
            $this->brand,
            $this->kind->value,
            $this->contextWindow,
            $this->maxOutputTokens,
            $this->inputModalities,
            $this->outputModalities,
            $this->capabilities,
            $this->pricing,
            $this->isFree,
        ]));
    }

    public function canonicalKey(): string
    {
        return CanonicalModelKey::from($this->modelId);
    }
}
