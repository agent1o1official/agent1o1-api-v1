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
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Deliberately NOT arbitrary code execution. `docs/NODES_CATALOG.md` flags
 * the old project's `CodeNode` as needing "its own security review at build
 * time" before ever accepting user-submitted PHP/JS to `eval()` or sandbox:
 * that review hasn't happened. Until it does, this node only runs a
 * whitelisted set of pure, side-effect-free operations against `$context`, so
 * the `Node`/engine wiring can be proven end-to-end without opening
 * a code-execution hole.
 */
#[AsNode(type: 'run_code', category: 'data-transform', icon: 'source-code')]
class RunCodeNode implements DeclaresEffect, Node
{
    private const array ALLOWED_OPERATIONS = ['set', 'copy', 'uppercase', 'lowercase', 'concat'];

    public function name(): string
    {
        return 'Run Code';
    }

    public function description(): string
    {
        return 'Runs a whitelisted set of pure operations (set/copy/uppercase/lowercase/concat) against the run context, not arbitrary code execution.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['operations'],
            'properties' => [
                'operations' => [
                    'type' => 'array',
                    'title' => 'Steps',
                    'description' => 'Run in order; each step writes one output key.',
                    'x-widget' => 'list',
                    'items' => [
                        'type' => 'object',
                        'required' => ['op', 'output'],
                        'properties' => [
                            'op' => Field::select('Operation', ['set' => 'Set a value', 'copy' => 'Copy a value', 'uppercase' => 'Uppercase', 'lowercase' => 'Lowercase', 'concat' => 'Join values']),
                            'output' => Field::text('Output key', null, 'full_name'),
                            'path' => Field::text('From path', 'Used by Copy, Uppercase and Lowercase.', 'input.name'),
                            'value' => Field::text('Value', 'Used by Set.'),
                            'paths' => Field::list('From paths', 'Used by Join values.', 'input.first_name'),
                        ],
                    ],
                ],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $output = [];

        foreach (Cast::rows($config['operations'] ?? []) as $operation) {
            $op = $operation['op'] ?? null;
            $path = Cast::string($operation['path'] ?? '');

            if (! in_array($op, self::ALLOWED_OPERATIONS, true)) {
                throw new InvalidArgumentException('Unsupported RunCodeNode operation ['.Cast::string($op).'].');
            }

            $output[Cast::string($operation['output'] ?? '')] = match ($op) {
                'set' => $operation['value'] ?? null,
                'copy' => Arr::get($context->input, $path),
                'uppercase' => Str::upper(Cast::string(Arr::get($context->input, $path))),
                'lowercase' => Str::lower(Cast::string(Arr::get($context->input, $path))),
                'concat' => implode('', array_map(fn (string $path): string => Cast::string(Arr::get($context->input, $path)), Cast::strings($operation['paths'] ?? []))),
            };
        }

        return $output;
    }
}
