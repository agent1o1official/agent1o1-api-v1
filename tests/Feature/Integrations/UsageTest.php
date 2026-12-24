<?php

declare(strict_types=1);

use App\Enums\Triggers\TriggerType;
use App\Models\Integrations\CatalogNodeOverride;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\NodeCategory;
use App\Models\Integrations\Secret;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/**
 * Make a workflow with the given draft steps, and publish others as its live version when given.
 *
 * @param  array<string, array{0: string, 1: array<string, mixed>}>  $draft  type and settings by step key
 * @param  array<string, array{0: string, 1: array<string, mixed>}>  $published
 * @param  array<string, mixed>  $attributes
 */
function workflowUsing(Workspace $workspace, string $name, array $draft, array $published = [], array $attributes = []): Workflow
{
    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => $name, 'slug' => str($name)->slug()->toString(), ...$attributes]);

    foreach ($draft as $key => [$type, $config]) {
        $workflow->nodes()->create(['key' => $key, 'type' => $type, 'config' => $config]);
    }

    if ($published !== []) {
        $nodes = array_map(fn (string $key, array $step): array => ['key' => $key, 'type' => $step[0], 'config' => $step[1]], array_keys($published), $published);
        $workflow->forceFill(['current_version_id' => $workflow->versions()->create(['version' => 1, 'graph' => ['nodes' => $nodes, 'edges' => []]])->id])->save();
    }

    return $workflow;
}

it('shows what an app offers, leaving out hidden nodes, and any problem with it', function (): void {
    $gmail = Connector::factory()->oauth()->create(['key' => 'gmail']);
    NodeCategory::query()->updateOrCreate(['slug' => 'gmail'], ['name' => 'Gmail', 'kind' => 'app', 'status' => 'degraded', 'status_note' => 'Sending is slow today.']);
    CatalogNodeOverride::query()->create(['node_type' => 'gmail_add_label', 'status' => 'hidden', 'note' => 'Broken since the last release.']);
    CatalogNodeOverride::query()->create(['node_type' => 'gmail_send_email', 'status' => 'beta', 'note' => 'New.']);

    $response = $this->getJson("/api/v1/connectors/{$gmail->id}")
        ->assertOk()
        ->assertJsonPath('data.connector.key', 'gmail')
        ->assertJsonPath('data.status', 'degraded')
        ->assertJsonPath('data.status_note', 'Sending is slow today.');

    $actions = $response->collect('data.actions')->keyBy('type');

    expect($response->collect('data.triggers')->pluck('name', 'type')->all())->toMatchArray(['gmail_list_messages' => 'Gmail: New email'])
        ->and($actions->get('gmail_send_email'))->toMatchArray(['flag' => 'beta', 'flag_note' => 'New.'])
        ->and($actions->has('gmail_list_messages'))->toBeTrue()
        ->and($actions->has('gmail_add_label'))->toBeFalse()
        ->and($actions->has('slack_send_message'))->toBeFalse()
        ->and($response->getContent())->not->toContain('Broken since the last release.');
});

it('lists the workflows that use an app, and how many of their steps run on the default account', function (): void {
    $gmail = Connector::factory()->oauth()->create(['key' => 'gmail']);
    $pinned = ['gmail_send_email', ['credential_id' => fake()->uuid()]];
    workflowUsing($this->workspace, 'Zed', ['a' => $pinned, 'b' => ['gmail_list_messages', []]]);
    workflowUsing($this->workspace, 'Live only', ['a' => ['transform', []]], ['a' => ['gmail_send_email', ['credential_id' => '']]]);
    workflowUsing($this->workspace, 'Both', ['a' => $pinned], ['a' => $pinned]);
    workflowUsing($this->workspace, 'Slack only', ['a' => ['slack_send_message', []]]);
    workflowUsing($this->workspace, 'Hidden loop', ['a' => $pinned], attributes: ['is_internal' => true]);
    workflowUsing($this->workspace, 'Deleted', ['a' => $pinned])->delete();
    workflowUsing(Workspace::factory()->create(), 'Foreign', ['a' => $pinned]);

    expect($this->getJson("{$this->base}/connectors/{$gmail->id}/usage")->assertOk()->collect('data.usage.workflows')->map(fn (array $use): array => Arr::except($use, 'id'))->all())->toBe([
        ['name' => 'Both', 'count' => 1, 'without_account' => 0, 'is_live' => true],
        ['name' => 'Live only', 'count' => 1, 'without_account' => 1, 'is_live' => true],
        ['name' => 'Zed', 'count' => 2, 'without_account' => 1, 'is_live' => false],
    ]);
});

it('counts an account the published version or a live trigger still uses after the draft moved off it', function (): void {
    $account = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::factory()->create()->id, 'created_by' => $this->workspace->owner_id, 'name' => 'Main', 'data' => ['api_key' => 'key_123']]);
    workflowUsing($this->workspace, 'Published', ['a' => ['gmail_send_email', []]], ['a' => ['gmail_send_email', ['credential_id' => $account->id]]]);
    $polling = workflowUsing($this->workspace, 'Polling', ['a' => ['transform', []]]);
    Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'workflow', 'target_id' => $polling->id, 'type' => TriggerType::Polling, 'config' => [], 'credential_id' => $account->id, 'is_active' => true]);

    $this->getJson("{$this->base}/connector-credentials/{$account->id}/usage")
        ->assertOk()
        ->assertJsonPath('data.usage.workflows.*.name', ['Polling', 'Published'])
        ->assertJsonPath('data.usage.workflows.*.count', [1, 1])
        ->assertJsonPath('data.usage.total', 2);
});

it('lists the workflows whose steps reference a secret, without counting it as used', function (): void {
    $secret = Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_KEY', 'value' => 'tok_live_1']);
    workflowUsing($this->workspace, 'Nested', ['a' => ['call_api', ['headers' => ['Authorization' => 'Bearer {{ secrets.API_KEY }}']]]]);
    workflowUsing($this->workspace, 'As variable', ['a' => ['transform', []]], ['a' => ['call_api', ['url' => 'https://example.com/{{ vars.API_KEY }}']]]);
    workflowUsing($this->workspace, 'Similar name', ['a' => ['call_api', ['body' => '{{ secrets.API_KEY_2 }} API_KEY']]]);
    workflowUsing(Workspace::factory()->create(), 'Foreign', ['a' => ['call_api', ['body' => '{{ secrets.API_KEY }}']]]);

    $response = $this->getJson("{$this->base}/secrets/{$secret->id}/usage")
        ->assertOk()
        ->assertJsonPath('data.usage.workflows.*.name', ['As variable', 'Nested'])
        ->assertJsonPath('data.usage.workflows.*.is_live', [true, false]);

    expect($response->getContent())->not->toContain('tok_live_1')
        ->and($secret->fresh()?->last_used_at)->toBeNull();
});

it("keeps another workspace's secret usage out of reach", function (): void {
    $foreign = Secret::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'key' => 'API_KEY', 'value' => 'x']);

    $this->getJson("{$this->base}/secrets/{$foreign->id}/usage")->assertNotFound();
    $this->getJson("/api/v1/workspaces/{$foreign->workspace_id}/secrets/{$foreign->id}/usage")->assertForbidden();
});
