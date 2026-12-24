<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\InputsOutputs;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Returns a value as part of the workflow's result. */
#[AsNode(type: 'workflow_output', category: 'inputs-outputs', icon: 'logout-square-01')]
final class WorkflowOutputNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    public const string TYPE = 'workflow_output';

    /** Get the node's name. */
    public function name(): string
    {
        return 'Output';
    }

    /** Describe the node. */
    public function description(): string
    {
        return "Returns a value as part of the workflow's result.";
    }

    /** Returning a value changes nothing outside the app. */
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
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                'name' => Field::text('Name', 'The key this value is returned under. Letters, numbers and underscores.', 'summary'),
                'value' => ['title' => 'Value', 'description' => "What to return, usually an earlier step's output.", 'x-widget' => 'textarea'],
            ],
        ];
    }

    /**
     * Describe what later steps can read.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['value' => ['title' => 'Value', 'description' => 'The value this output returned.']]];
    }

    /** Return the value. */
    public function execute(NodeContext $context, array $config): array
    {
        return ['value' => $config['value'] ?? null];
    }
}
