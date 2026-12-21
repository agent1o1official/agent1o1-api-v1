<?php

declare(strict_types=1);

use App\Ai\Tools\Runtime\NodeTool;
use App\Data\Runtime\NodeBinding;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Orb\Capabilities\AppCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'orb']);
});

/**
 * Connect an app account in the workspace, the owner's own unless shared or someone else's.
 *
 * @param  array<string, mixed>  $attributes
 */
function orbAppAccount(Workspace $workspace, string $app, ConnectorCredentialScope $scope, ?User $creator = null, array $attributes = []): ConnectorCredential
{
    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => Connector::query()->where('key', $app)->sole()->id,
        'created_by' => ($creator ?? $workspace->owner)->id,
        'scope' => $scope,
        'name' => "{$app} account",
        'data' => ['access_token' => 'token-'.fake()->uuid()],
        ...$attributes,
    ]);
}

/**
 * Get the steps Orb may use for the owner.
 *
 * @return list<string>
 */
function orbToolTypes(Session $session): array
{
    return array_column(resolve(AppCapabilities::class)->bindings($session), 'type');
}

it('offers the steps of the apps the member connected, and only those', function (): void {
    orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Personal);

    $types = orbToolTypes($this->session);

    expect($types)->toContain('gmail_send_email', 'gmail_list_messages')
        ->and(array_filter($types, fn (string $type): bool => str_starts_with($type, 'slack_')))->toBe([]);
});

it("falls back to the workspace's shared account, but never a teammate's own", function (): void {
    orbAppAccount($this->workspace, 'slack', ConnectorCredentialScope::Team);
    $teammate = workspaceMember($this->workspace, Role::Member);
    orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Personal, $teammate);

    $types = orbToolTypes($this->session);

    expect($types)->toContain('slack_post_message')
        ->and(array_filter($types, fn (string $type): bool => str_starts_with($type, 'gmail_')))->toBe([]);
});

it('skips accounts that ran out and cannot be renewed', function (): void {
    orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Personal, attributes: ['expires_at' => now()->subDay()]);

    expect(orbToolTypes($this->session))->toBe([]);
});

it("prefers the member's own account over a shared one", function (): void {
    orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Team);
    $personal = orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Personal);

    expect(resolve(AppCapabilities::class)->accountFor($this->workspace->id, $this->workspace->owner_id, ['gmail'])?->id)->toBe($personal->id);
});

it("takes each step's effect from its node and keeps the account out of the tool's settings", function (): void {
    orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Personal);
    $message = $this->session->messages()->create(['role' => 'user', 'content' => 'Go']);
    $turn = Turn::query()->create(['session_id' => $this->session->id, 'user_message_id' => $message->id, 'status' => 'running']);
    $tools = collect(resolve(AppCapabilities::class)->bindings($this->session))
        ->keyBy('type')
        ->map(fn (NodeBinding $binding): NodeTool => new NodeTool(resolve(NodeRegistry::class)->resolve($binding->type), $binding, $turn));

    expect($tools['gmail_list_messages']->effect([]))->toBe(ActionEffect::Read)
        ->and($tools['gmail_send_email']->effect([]))->toBe(ActionEffect::External)
        ->and(array_keys($tools['gmail_send_email']->schema(new JsonSchemaTypeFactory)))->not->toContain('credential_id', 'access_token');
});

it('lists the apps and which account orb uses in each', function (): void {
    orbAppAccount($this->workspace, 'gmail', ConnectorCredentialScope::Personal, attributes: ['name' => 'Work Gmail']);
    Passport::actingAs($this->workspace->owner);

    $apps = collect($this->getJson("/api/v1/workspaces/{$this->workspace->id}/orb/apps")->assertOk()->json('data.apps'))->keyBy('key');

    expect($apps['gmail'])->toMatchArray(['connected' => true, 'account' => 'Work Gmail', 'shared' => false])
        ->and($apps['slack']['connected'])->toBeFalse();
});
