<?php

declare(strict_types=1);

use App\Actions\Orb\CreateRule;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Orb\TaskOrigin;
use App\Enums\Workspaces\Role;
use App\Exceptions\Orb\RuleRefused;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\Rule;
use App\Models\Orb\Task;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('connectors');
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note'), new FakeActionTool('stripe_create_payment', ActionEffect::Write), new FakeActionTool('archive_board', ActionEffect::Destructive)];
        }
    });
    $this->workspace = Workspace::factory()->create();
    $this->teammate = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $this->teammate->id, 'role' => Role::Member, 'joined_at' => now()]);
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
});

/** Connect an app account in the workspace, someone's own or shared with the team. */
function appsAccount(Workspace $workspace, string $app, ?User $owner): ConnectorCredential
{
    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => Connector::query()->where('key', $app)->sole()->id,
        'created_by' => $owner?->id,
        'scope' => $owner instanceof User ? ConnectorCredentialScope::Personal : ConnectorCredentialScope::Team,
        'name' => "{$app} account",
        'data' => ['access_token' => 'token'],
    ]);
}

it('lists the apps Orb can work in for the member and through which account, never a teammate\'s', function (): void {
    appsAccount($this->workspace, 'gmail', $this->workspace->owner);
    appsAccount($this->workspace, 'slack', $this->teammate);
    appsAccount($this->workspace, 'github', null);

    $apps = collect($this->getJson("{$this->base}/apps")->assertOk()->json('data.apps'))->keyBy('key');

    expect($apps->count())->toBe(Connector::query()->where('is_active', true)->count())
        ->and($apps['gmail'])->toMatchArray(['connected' => true, 'account' => 'gmail account', 'shared' => false])
        ->and($apps['github'])->toMatchArray(['connected' => true, 'account' => 'github account', 'shared' => true])
        ->and($apps['slack'])->toMatchArray(['connected' => false, 'account' => null, 'shared' => false]);
});

it('lists the actions a rule can cover with the member\'s current rule, and only takes rules for those', function (): void {
    appsAccount($this->workspace, 'gmail', $this->workspace->owner);
    $this->postJson("{$this->base}/rules", ['tool' => 'send_note', 'effect' => 'deny', 'description' => 'Never send notes'])->assertCreated();
    $this->postJson("{$this->base}/rules", ['tool' => 'send_note', 'description' => 'Notes to my team', 'recipients' => ['@acme.com']])->assertCreated();

    $tools = collect($this->getJson("{$this->base}/rules/tools")->assertOk()->json('data.tools'))->keyBy('name');

    expect($tools['send_note'])->toMatchArray(['effect' => 'external', 'can_allow' => true, 'narrower_rules' => 1])
        ->and($tools['send_note']['rule']['effect'])->toBe('deny')
        ->and($tools['stripe_create_payment'])->toMatchArray(['can_allow' => false, 'rule' => null])
        ->and($tools['add_rule']['can_allow'])->toBeFalse()
        ->and($tools['gmail_send_email'] ?? null)->toMatchArray(['app' => 'gmail'])
        ->and($tools->has('slack_send_message'))->toBeFalse();

    $this->postJson("{$this->base}/rules", ['tool' => 'gmail_send_email', 'description' => 'Send my emails'])->assertCreated();
    $this->postJson("{$this->base}/rules", ['tool' => 'slack_send_message', 'description' => 'Post to Slack'])->assertUnprocessable()->assertJsonValidationErrors('tool');
    $this->postJson("{$this->base}/rules", ['tool' => 'made_up_tool', 'description' => 'Anything'])->assertUnprocessable()->assertJsonValidationErrors('tool');
});

it('refuses a rule that lets a destructive action run, as the list shows', function (): void {
    expect(collect($this->getJson("{$this->base}/rules/tools")->assertOk()->json('data.tools'))->firstWhere('name', 'archive_board'))->toMatchArray(['effect' => 'destructive', 'can_allow' => false]);

    $this->postJson("{$this->base}/rules", ['tool' => 'archive_board', 'description' => 'Archive boards'])->assertUnprocessable();
    $this->postJson("{$this->base}/rules", ['tool' => 'archive_board', 'effect' => 'deny', 'description' => 'Never archive boards'])->assertCreated();

    expect(fn (): Rule => resolve(CreateRule::class)->handle($this->workspace->owner, $this->workspace, 'archive_board', 'Archive boards when Orb is asked to'))->toThrow(RuleRefused::class);
});

it('never lists another workspace\'s handoff reply among the member\'s actions', function (): void {
    $other = Workspace::factory()->create();
    Task::query()->create(['workspace_id' => $other->id, 'user_id' => $other->owner_id, 'thread_id' => null, 'title' => 'Customer handoff', 'origin' => TaskOrigin::Handoff]);

    $names = collect($this->getJson("{$this->base}/rules/tools")->assertOk()->json('data.tools'))->pluck('name');

    expect($names)->not->toContain('reply_to_customer');
});
