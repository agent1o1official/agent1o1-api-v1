<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Pauses before the next step runs; the engine applies the wait, so no worker is held. */
#[AsNode(type: 'delay', category: 'flow-logic', icon: 'timer-01')]
final class DelayNode implements DeclaresEffect, Node
{
    public const int MAX_SECONDS = 604800;

    /** Get the node's name. */
    public function name(): string
    {
        return 'Delay';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Pauses before the next node runs, for a configured number of seconds.';
    }

    /** Waiting changes nothing outside the app. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['seconds'], 'properties' => [
            'seconds' => Field::integer('Wait for (seconds)', 'Up to 7 days (604800 seconds).', 60, 0, self::MAX_SECONDS),
        ]];
    }

    /** Report how long to wait. */
    public function execute(NodeContext $context, array $config): array
    {
        return ['seconds' => min(self::MAX_SECONDS, max(0, Cast::int($config['seconds'] ?? 0)))];
    }
}
