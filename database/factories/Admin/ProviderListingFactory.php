<?php

declare(strict_types=1);

namespace Database\Factories\Admin;

use App\Enums\Admin\ProviderModelKind;
use App\Models\Admin\ProviderListing;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\Discovery\CanonicalModelKey;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<ProviderListing>
 */
class ProviderListingFactory extends Factory
{
    #[Override]
    protected $model = ProviderListing::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $modelId = 'model-'.fake()->unique()->numberBetween(1, 9999999);

        return [
            'provider' => 'openai',
            'model_id' => $modelId,
            'canonical_key' => CanonicalModelKey::from($modelId),
            'display_name' => ucwords(str_replace('-', ' ', $modelId)),
            'brand' => 'openai',
            'kind' => ProviderModelKind::Chat,
            'context_window' => 128000,
            'max_output_tokens' => null,
            'input_modalities' => ['text'],
            'output_modalities' => ['text'],
            'capabilities' => null,
            'pricing' => null,
            'is_free' => false,
            'enriched_from' => null,
            'fingerprint' => hash('sha1', $modelId),
            'raw' => ['id' => $modelId],
            'first_seen_at' => now()->subMonth(),
            'last_seen_at' => now(),
        ];
    }

    /**
     * A model as OpenRouter lists it: a `vendor/model` id with its list price.
     */
    public function openrouter(string $modelId = 'anthropic/claude-haiku-4.5'): static
    {
        return $this->state(fn (): array => [
            'provider' => 'openrouter',
            'model_id' => $modelId,
            'canonical_key' => CanonicalModelKey::from($modelId),
            'brand' => str_contains($modelId, '/') ? strstr($modelId, '/', true) : null,
            'capabilities' => ['tool_use' => true, 'vision' => true, 'reasoning' => false, 'structured_output' => true],
            'pricing' => ['input' => 1.0, 'output' => 5.0, 'cache_read' => null, 'cache_write' => null],
            'fingerprint' => hash('sha1', 'openrouter:'.$modelId),
            'raw' => ['id' => $modelId],
        ]);
    }

    /**
     * A specific model id on a specific provider.
     */
    public function listed(string $provider, string $modelId): static
    {
        return $this->state(fn (): array => [
            'provider' => $provider,
            'model_id' => $modelId,
            'canonical_key' => CanonicalModelKey::from($modelId),
            'fingerprint' => hash('sha1', "{$provider}:{$modelId}"),
            'raw' => ['id' => $modelId],
        ]);
    }

    /**
     * @param  array{input: float, output: float, cache_read?: float|null, cache_write?: float|null}  $pricing
     */
    public function priced(array $pricing): static
    {
        return $this->state(fn (): array => ['pricing' => [...['cache_read' => null, 'cache_write' => null], ...$pricing]]);
    }

    public function linkedTo(ModelCatalog $catalog): static
    {
        return $this->state(fn (): array => ['model_catalog_id' => $catalog->id]);
    }

    public function ignored(): static
    {
        return $this->state(fn (): array => ['ignored_at' => now()->subDay()]);
    }

    public function missing(int $days = 1): static
    {
        return $this->state(fn (): array => ['missing_since' => now()->subDays($days)]);
    }

    public function recent(): static
    {
        return $this->state(fn (): array => ['first_seen_at' => now()->subDay()]);
    }

    public function kind(ProviderModelKind $kind): static
    {
        return $this->state(fn (): array => ['kind' => $kind]);
    }
}
