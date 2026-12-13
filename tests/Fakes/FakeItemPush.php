<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Triggers\ItemPushSource;
use App\Contracts\Triggers\ProviderIngress;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/** A provider whose events carry the item, standing in for a chat app. */
final class FakeItemPush implements ItemPushSource, ProviderIngress
{
    public bool $enabled = true;

    public function provider(): string
    {
        return 'acme';
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function supports(Trigger $trigger): bool
    {
        return ($trigger->config['node_type'] ?? null) === 'rss_read' && $this->team($trigger) !== null;
    }

    public function routingKeyFor(Trigger $trigger, ?ProviderWatch $watch = null): ?string
    {
        return $this->team($trigger);
    }

    private function team(Trigger $trigger): ?string
    {
        $team = Cast::array($trigger->config['node_config'] ?? [])['team'] ?? null;

        return is_string($team) ? $team : null;
    }

    public function accessWarning(Trigger $trigger): ?string
    {
        return null;
    }

    public function accepts(Trigger $trigger, array $item): bool
    {
        return ($item['channel'] ?? null) !== 'muted';
    }

    public function itemFor(array $event): array
    {
        return Cast::array($event['message'] ?? []);
    }

    public function itemId(array $item): string
    {
        return is_string($item['id'] ?? null) ? $item['id'] : '';
    }

    public function verify(Request $request): bool
    {
        return $request->header('X-Acme-Secret') === 'shh';
    }

    public function handshake(Request $request): ?array
    {
        return $request->input('type') === 'ping' ? ['pong' => true] : null;
    }

    public function events(Request $request): array
    {
        return [['event_id' => $request->string('id')->toString(), 'event_type' => 'message', 'routing_key' => $request->string('team')->toString(), 'payload' => ['message' => $request->array('message')]]];
    }
}
