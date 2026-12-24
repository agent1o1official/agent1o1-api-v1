<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Contracts\Triggers\ProviderIngress;
use App\Contracts\Triggers\PushTriggerSource;
use App\Models\Triggers\Trigger;
use Illuminate\Container\Attributes\Singleton;

/** Know the providers that can push events to triggers: one source and one ingress each. */
#[Singleton]
final class PushSources
{
    /** @var array<string, PushTriggerSource> */
    private array $sources = [];

    /** @var array<string, ProviderIngress> */
    private array $ingresses = [];

    /** Register a provider's source and the door its events arrive at. */
    public function register(PushTriggerSource $source, ProviderIngress $ingress): void
    {
        $this->sources[$source->provider()] = $source;
        $this->ingresses[$ingress->provider()] = $ingress;
    }

    /** Find the switched-on source that can push to the trigger. */
    public function forTrigger(Trigger $trigger): ?PushTriggerSource
    {
        foreach ($this->sources as $source) {
            if ($source->isEnabled() && $source->supports($trigger)) {
                return $source;
            }
        }

        return null;
    }

    /** Find the source for a provider. */
    public function source(string $provider): ?PushTriggerSource
    {
        return $this->sources[$provider] ?? null;
    }

    /** Find a provider's ingress, while its push is on. */
    public function ingress(string $provider): ?ProviderIngress
    {
        $source = $this->sources[$provider] ?? null;

        return $source?->isEnabled() === true ? $this->ingresses[$provider] ?? null : null;
    }

    /** Determine whether any provider's push is on. */
    public function anyEnabled(): bool
    {
        return array_any($this->sources, fn (PushTriggerSource $source): bool => $source->isEnabled());
    }
}
