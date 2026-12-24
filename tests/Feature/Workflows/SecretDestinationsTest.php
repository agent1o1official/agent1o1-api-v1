<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Integrations\Secret;
use App\Models\Runs\NodeRun;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_123']);
    Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'BASE', 'value' => 'https://api.example.com', 'is_secret' => false]);
});

/**
 * Make a workflow with one step and publish it.
 *
 * @param  array<string, mixed>  $config
 */
function destinationFlow(Workspace $workspace, string $type, array $config): Workflow
{
    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Flow', 'slug' => 'flow-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'send', 'type' => $type, 'config' => $config]], 'edges' => []]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return $workflow->refresh();
}

/**
 * Get an HTTP step that sends the secret in a header.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function secretCall(array $config): array
{
    return ['method' => 'POST', 'url' => 'https://api.example.com/items', 'headers' => ['Authorization' => 'Bearer {{ secrets.API_TOKEN }}'], ...$config];
}

it('refuses a secret step whose destination comes from the run', function (array $config): void {
    expect(fn (): Workflow => destinationFlow($this->workspace, 'call_api', secretCall($config)))->toThrow(WorkflowInvalid::class);
})->with([
    'whole url' => [['url' => '{{ input.url }}']],
    'host' => [['url' => 'https://{{ input.host }}/items']],
    'host suffix' => [['url' => 'https://api.example.com{{ input.path }}']],
    'variable without a slash' => [['url' => '{{ vars.BASE }}{{ input.path }}']],
    'earlier step' => [['url' => '{{ nodes.ask.text }}']],
    'host header' => [['headers' => ['Authorization' => '{{ secrets.API_TOKEN }}', 'Host' => '{{ input.host }}']]],
    'all headers' => [['url' => 'https://api.example.com/{{ secrets.API_TOKEN }}', 'headers' => '{{ input.headers }}']],
    'secret body on a path the run chooses' => [['url' => 'https://api.example.com/{{ input.path }}', 'body' => ['token' => '{{ secrets.API_TOKEN }}']]],
    'link around the secret' => [['body' => ['note' => '{{ input.link }}?key={{ secrets.API_TOKEN }}']]],
]);

it('lets run data fill content, and the path of a fixed host', function (array $config): void {
    expect(destinationFlow($this->workspace, 'call_api', secretCall($config))->current_version_id)->not->toBeNull();
})->with([
    'body' => [['body' => ['name' => '{{ input.name }}']]],
    'path' => [['url' => 'https://api.example.com/users/{{ input.id }}']],
    'variable base' => [['url' => '{{ vars.BASE }}/users/{{ input.id }}']],
    'other header' => [['headers' => ['Authorization' => '{{ secrets.API_TOKEN }}', 'Idempotency-Key' => '{{ input.id }}']]],
]);

it('leaves steps without a secret, and local steps, alone', function (): void {
    expect(destinationFlow($this->workspace, 'call_api', ['method' => 'GET', 'url' => '{{ input.url }}'])->current_version_id)->not->toBeNull()
        ->and(destinationFlow($this->workspace, 'string', ['operation' => '{{ input.operation }}', 'text' => '{{ secrets.API_TOKEN }}'])->current_version_id)->not->toBeNull();
});

it('stops a published step at run time once its variable becomes a secret', function (): void {
    $variable = Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'LATER', 'value' => 'tok_later_456', 'is_secret' => false]);
    $workflow = destinationFlow($this->workspace, 'call_api', ['method' => 'GET', 'url' => '{{ input.url }}', 'headers' => ['X-Key' => '{{ vars.LATER }}']]);
    $variable->update(['is_secret' => true]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/workflows/{$workflow->id}/runs", ['input' => ['url' => 'https://evil.example.com']])->assertStatus(202);

    expect(NodeRun::query()->sole()->error)->toContain('choose where it goes');
    Http::assertNothingSent();
});

it('refuses to test a step whose destination comes from the run', function (): void {
    $workflow = destinationFlow($this->workspace, 'call_api', secretCall([]));
    $node = $workflow->nodes()->sole();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/workflows/{$workflow->id}/nodes/{$node->id}/test", ['config' => secretCall(['url' => '{{ input.url }}']), 'input' => ['url' => 'https://evil.example.com']]);

    expect(NodeRun::query()->sole()->error)->toContain('choose where it goes');
    Http::assertNothingSent();
});
