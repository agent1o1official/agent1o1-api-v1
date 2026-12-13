<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\HandledByEngine;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use LogicException;

/** Base for the flow steps the engine carries out itself; they describe their settings, and are never called directly. */
abstract class EngineNode implements DeclaresEffect, HandledByEngine, Node
{
    /** Steering a run changes nothing outside the app. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /** Refuse to run outside the engine. */
    public function execute(NodeContext $context, array $config): array
    {
        throw new LogicException("The {$this->name()} step only runs inside a workflow run.");
    }
}
