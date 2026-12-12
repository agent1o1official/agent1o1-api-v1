<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Arr;

/**
 * Reshapes data: `config.mapping` is `{output_key: "dot.path.into.context"}`.
 * Paths are resolved against `$context` as-is: templating
 * (`{{ node.output }}` expressions) lands in Stage 5, see
 * docs/WORKFLOWS_AGENTS_BUILD_PLAN.md.
 */
#[AsNode(type: 'transform', category: 'data-transform', icon: 'arrow-data-transfer-horizontal')]
class TransformNode implements DeclaresEffect, Node
{
    public function name(): string
    {
        return 'Transform';
    }

    public function description(): string
    {
        return 'Reshapes data by mapping output keys to dot-paths into the run context.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['mapping'],
            'properties' => [
                'mapping' => Field::keyValue('Fields', 'Each output key is set from a path into the run, e.g. nodes.fetch.output.email or input.name.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $output = [];

        foreach (Cast::array($config['mapping'] ?? []) as $outputKey => $path) {
            $output[$outputKey] = Arr::get($context->input, Cast::string($path));
        }

        return $output;
    }
}
