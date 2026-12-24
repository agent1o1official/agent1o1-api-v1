<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\TriggersEvents;

use App\Services\Integrations\Registry\AsNode;

/** Marks where a manual run starts; kept so workflows that hold one still save and run. */
#[AsNode(type: 'manual_trigger', category: 'triggers-events', icon: 'play', listed: false)]
final class ManualTriggerNode extends TriggerNode
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Manual Trigger';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Starts the workflow when someone clicks Run or calls the run API.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'properties' => []];
    }

    /** Get how its runs arrive. */
    protected function source(): string
    {
        return 'manual';
    }
}
