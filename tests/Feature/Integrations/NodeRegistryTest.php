<?php

declare(strict_types=1);

use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\AiAutomation\AskAiNode;
use App\Services\Integrations\Nodes\DataTransform\ArrayNode;
use App\Services\Integrations\Nodes\DataTransform\CallApiNode;
use App\Services\Integrations\Nodes\DataTransform\DateTimeNode;
use App\Services\Integrations\Nodes\DataTransform\JsonNode;
use App\Services\Integrations\Nodes\DataTransform\MathNode;
use App\Services\Integrations\Nodes\DataTransform\RunCodeNode;
use App\Services\Integrations\Nodes\DataTransform\SetVariableNode;
use App\Services\Integrations\Nodes\DataTransform\StringNode;
use App\Services\Integrations\Nodes\DataTransform\TransformNode;
use App\Services\Integrations\Nodes\FlowLogic\FilterNode;
use App\Services\Integrations\Nodes\FlowLogic\RouterNode;
use App\Services\Integrations\Registry\NodeCatalog;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('registers every core node under its own type', function (): void {
    $registry = resolve(NodeRegistry::class);

    foreach ([
        'transform' => TransformNode::class,
        'call_api' => CallApiNode::class,
        'run_code' => RunCodeNode::class,
        'router' => RouterNode::class,
        'filter' => FilterNode::class,
        'ask_ai' => AskAiNode::class,
        'set_variable' => SetVariableNode::class,
        'string' => StringNode::class,
        'json' => JsonNode::class,
        'array' => ArrayNode::class,
        'math' => MathNode::class,
        'date_time' => DateTimeNode::class,
    ] as $type => $class) {
        expect($registry->has($type))->toBeTrue()
            ->and($registry->resolve($type))->toBeInstanceOf(Node::class)->toBeInstanceOf($class)
            ->and($registry->descriptor($type)?->type)->toBe($type);
    }
});

it('refuses a type no node has, custom nodes included', function (string $type): void {
    expect(resolve(NodeRegistry::class)->has($type))->toBeFalse()
        ->and(fn (): Node => resolve(NodeRegistry::class)->resolve($type))->toThrow(InvalidArgumentException::class);
})->with(['does-not-exist', 'custom:1']);

it('gives core nodes their own icon and app nodes their category icon', function (): void {
    syncSetup('app-node-categories');

    $icons = resolve(NodeCatalog::class)->entries()->pluck('icon', 'type');

    expect($icons['call_api'])->toBe('api')
        ->and($icons['run_code'])->toBe('source-code')
        ->and($icons['loop'])->toBe('repeat')
        ->and($icons['github_list_repos'])->toBe('github');
});
