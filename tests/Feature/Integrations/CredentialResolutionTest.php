<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake(['api.github.com/repos/acme/widgets' => Http::response(['id' => 1])]);
    $this->workspace = Workspace::factory()->create();
    $this->github = Connector::factory()->create(['key' => 'github', 'name' => 'GitHub']);
});

/**
 * Connect a GitHub account in a workspace.
 *
 * @param  array<string, mixed>  $attributes
 */
function githubAccount(Workspace $workspace, Connector $connector, string $token, array $attributes = []): ConnectorCredential
{
    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => $connector->id,
        'name' => $token,
        'data' => ['access_token' => $token],
        ...$attributes,
    ]);
}

/**
 * Read the repository with the GitHub step, as the person.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function readRepo(Workspace $workspace, array $config = [], ?string $userId = null): array
{
    return resolve(NodeRegistry::class)->resolve('github_get_repo')->execute(new NodeContext($workspace->id, $userId), ['repo' => 'acme/widgets', ...$config]);
}

/** Determine whether GitHub was called with the token. */
function sentWithToken(string $token): void
{
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', "Bearer {$token}"));
}

it('runs with the account a step names and counts it as used', function (): void {
    $credential = githubAccount($this->workspace, $this->github, 'gh-from-credential');

    readRepo($this->workspace, ['credential_id' => $credential->id]);

    sentWithToken('gh-from-credential');
    expect($credential->fresh()?->last_used_at)->not->toBeNull();
});

it('refuses an account from another workspace or another app, even when named', function (): void {
    $foreign = githubAccount(Workspace::factory()->create(), $this->github, 'gh-foreign');
    $slack = githubAccount($this->workspace, Connector::factory()->create(['key' => 'slack']), 'slack-token');

    expect(fn (): array => readRepo($this->workspace, ['credential_id' => $foreign->id]))->toThrow(ConnectorFailed::class, "isn't connected in this workspace")
        ->and(fn (): array => readRepo($this->workspace, ['credential_id' => $slack->id]))->toThrow(ConnectorFailed::class, "isn't connected in this workspace");
    Http::assertNothingSent();
});

it("falls back to the workspace's only account when the step names none", function (): void {
    githubAccount($this->workspace, $this->github, 'gh-team-default');

    readRepo($this->workspace);

    sentWithToken('gh-team-default');
});

it('falls back to the account marked default among several, and to none when no default is marked', function (): void {
    githubAccount($this->workspace, $this->github, 'gh-not-default');
    $default = githubAccount($this->workspace, $this->github, 'gh-default');

    expect(fn (): array => readRepo($this->workspace))->toThrow(ConnectorFailed::class, 'Connect a GitHub account');

    $default->markAsDefault();
    readRepo($this->workspace);

    sentWithToken('gh-default');
});

it("prefers the person's own personal account over the workspace's", function (): void {
    githubAccount($this->workspace, $this->github, 'gh-team');
    githubAccount($this->workspace, $this->github, 'gh-personal', ['scope' => ConnectorCredentialScope::Personal, 'created_by' => $this->workspace->owner_id]);

    readRepo($this->workspace, userId: $this->workspace->owner_id);

    sentWithToken('gh-personal');
});

it("refuses another member's personal account even when named, but lets its owner use it", function (): void {
    $teammate = User::factory()->create();
    $personal = githubAccount($this->workspace, $this->github, 'gh-private', ['scope' => ConnectorCredentialScope::Personal, 'created_by' => $teammate->id]);

    expect(fn (): array => readRepo($this->workspace, ['credential_id' => $personal->id], $this->workspace->owner_id))->toThrow(ConnectorFailed::class, "isn't connected in this workspace");

    readRepo($this->workspace, ['credential_id' => $personal->id], $teammate->id);

    sentWithToken('gh-private');
});

it('asks for a reconnect for an account that ran out and cannot be renewed', function (): void {
    $credential = githubAccount($this->workspace, $this->github, 'gh-old', ['expires_at' => now()->subMinute()]);

    expect(fn (): array => readRepo($this->workspace, ['credential_id' => $credential->id]))->toThrow(ConnectorFailed::class, 'needs to be reconnected');
});
