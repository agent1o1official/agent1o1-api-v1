<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Triggers\ProviderIngress;
use App\Contracts\Triggers\WatchedTriggerSource;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** A provider that only says something changed through a watch, standing in for a mailbox. */
final class FakeWatchedPush implements ProviderIngress, WatchedTriggerSource
{
    public int $created = 0;

    public int $deleted = 0;

    public bool $failRenewal = false;

    public function provider(): string
    {
        return 'mailbox';
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function supports(Trigger $trigger): bool
    {
        return isset($trigger->config['url']);
    }

    public function routingKeyFor(Trigger $trigger, ?ProviderWatch $watch = null): ?string
    {
        return $watch?->external_id;
    }

    public function accessWarning(Trigger $trigger): ?string
    {
        return null;
    }

    public function watchKeyFor(Trigger $trigger): string
    {
        return 'inbox';
    }

    public function createWatch(ProviderWatch $watch, Trigger $trigger): void
    {
        $this->created++;
        $watch->forceFill(['external_id' => 'w-'.$this->created, 'expires_at' => now()->addDay(), 'renew_at' => now()->addHours(20)]);
    }

    public function renewWatch(ProviderWatch $watch): void
    {
        if ($this->failRenewal) {
            throw new RuntimeException('Provider down.');
        }

        $watch->forceFill(['external_id' => 'w-renewed', 'expires_at' => now()->addDay(), 'renew_at' => now()->addHours(20)]);
    }

    public function deleteWatch(ProviderWatch $watch): void
    {
        $this->deleted++;
    }

    public function verify(Request $request): bool
    {
        return true;
    }

    public function handshake(Request $request): array|Response|null
    {
        return null;
    }

    public function events(Request $request): array
    {
        return [['event_id' => $request->string('id')->toString(), 'event_type' => $request->string('type', 'change')->toString(), 'routing_key' => $request->string('watch')->toString(), 'payload' => []]];
    }
}
