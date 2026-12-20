<?php

declare(strict_types=1);

use App\Ai\Agents\Agents\ActionReviewerAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Agents\PlanStatus;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\MessageKind;
use App\Enums\Runtime\TurnStatus;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentPlan;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Orb\Message as OrbMessage;
use App\Models\Runtime\Message;
use App\Models\Runtime\ToolCall as ToolCallRecord;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Notifications\Approvals\ApprovalNeeded;
use App\Services\Agents\Safety\RuleConditions;
use App\Services\Approvals\ApprovalLinks;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note'), new FakeActionTool('wipe_records', ActionEffect::Destructive)];
        }
    });
    $this->workspace = Workspace::factory()->create(['timezone' => 'UTC']);
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Make an agent and talk to its draft. */
function ruledAgent(object $test, array $attributes = [], string $text = 'Send it'): Agent
{
    $agent = Agent::query()->findOrFail($test->postJson("{$test->api}/agents", ['name' => 'Helper', 'instructions' => 'Help.', ...$attributes])->assertCreated()->json('data.agent.id'));
    $test->conversation = $test->postJson("{$test->api}/agents/{$agent->id}/conversations", ['draft' => true, 'text' => $text])->assertCreated()->json('data.conversation');

    return $agent;
}

/** Decide the one approval waiting. */
function decide(object $test, array $decision = ['decision' => 'approve'])
{
    return $test->postJson("{$test->api}/approvals/".Approval::query()->where('status', ApprovalStatus::Pending)->sole()->id.'/decision', $decision);
}

it('asks the person a question and carries on with their answer', function (): void {
    RuntimeAgent::fake([new ToolCall('q1', 'ask_user', ['question' => 'Which plan?', 'options' => ['Basic', 'Pro'], 'allow_other' => true]), '', 'Pro it is.']);
    ruledAgent($this, ['autonomy' => 'autopilot']);

    $approval = Approval::query()->sole();
    expect($approval->title)->toBe('Which plan?')
        ->and(array_column($approval->form['fields'], 'options'))->toBe([['Basic', 'Pro'], []])
        ->and(Turn::query()->sole()->status)->toBe(TurnStatus::AwaitingApproval);

    decide($this, ['decision' => 'approve', 'inputs' => ['answer' => 'Enterprise']])->assertUnprocessable();
    decide($this, ['decision' => 'approve', 'inputs' => ['answer' => 'Pro']])->assertOk();

    expect(Message::query()->where('role', 'decision')->value('content'))->toContain("they answered:\nYour answer: Pro")
        ->and(Message::query()->where('role', 'assistant')->latest('id')->value('content'))->toBe('Pro it is.');
});

it('changes nothing in plan mode until a plan is approved, then runs each step once', function (): void {
    $plan = new ToolCall('p1', 'submit_plan', ['goal' => 'Tell Sam', 'steps' => [['tool' => 'send_note', 'summary' => 'Write to Sam', 'arguments_json' => '{"to":"Sam@example.com"}']]]);
    $note = fn (string $id): ToolCall => new ToolCall($id, 'send_note', ['to' => 'sam@example.com']);
    RuntimeAgent::fake([$note('c1'), $plan, 'Here is my plan.', $note('c2'), $note('c3'), 'Done, and one more is waiting.']);
    ruledAgent($this, ['autonomy' => 'plan']);

    expect(FakeActionTool::$ran)->toBe([])
        ->and(ToolCallRecord::query()->where('tool_call_id', 'c1')->value('result'))->toContain('propose a plan');
    $approval = Approval::query()->sole();
    expect($approval->title)->toBe('Approve this plan')->and($approval->content_preview)->toContain('1. Write to Sam');

    decide($this)->assertOk();

    expect(FakeActionTool::$ran)->toHaveCount(1)
        ->and(AgentPlan::query()->sole()->status)->toBe(PlanStatus::Done)
        ->and(Approval::query()->where('status', ApprovalStatus::Pending)->sole()->recommendation_reason)->toBe("It isn't part of the plan you approved.");
});

it('lists a conversation\'s plans, skips a step, and runs the rest of an approved plan at once', function (): void {
    $step = fn (string $to): array => ['tool' => 'send_note', 'summary' => "Write to {$to}", 'arguments_json' => json_encode(['to' => $to])];
    $note = fn (string $id, string $to): ToolCall => new ToolCall($id, 'send_note', ['to' => $to]);
    RuntimeAgent::fake([new ToolCall('p1', 'submit_plan', ['goal' => 'Tell everyone', 'steps' => [$step('Sam'), $step('Ana'), $step('Bo')]]), 'Here is my plan.', 'I will start when you say.', $note('c1', 'Sam'), $note('c2', 'Bo'), 'All done.']);
    $agent = ruledAgent($this, ['autonomy' => 'plan']);
    decide($this)->assertOk();
    $plans = "{$this->api}/agents/{$agent->id}/conversations/{$this->conversation['id']}/plans";

    $plan = $this->getJson($plans)->assertOk()->assertJsonCount(1, 'data.plans')->assertJsonPath('data.plans.0.steps.1.state', 'pending')->json('data.plans.0');

    $this->patchJson("{$plans}/{$plan['id']}", ['skip_step' => 1])->assertOk()->assertJsonPath('data.plan.steps.1.state', 'skipped');
    $this->patchJson("{$plans}/{$plan['id']}", ['skip_step' => 1])->assertStatus(409);
    $this->patchJson("{$plans}/{$plan['id']}", ['run' => true])->assertStatus(202);

    expect(FakeActionTool::$ran)->toHaveCount(2)
        ->and(AgentPlan::query()->sole()->status)->toBe(PlanStatus::Done);
    $this->patchJson("{$plans}/{$plan['id']}", ['run' => true])->assertStatus(409);
});

it('lets the reviewer pass low-risk actions in smart mode, and asks about the rest', function (): void {
    ActionReviewerAgent::fake([['risk' => 'low', 'reason' => 'They asked for it.'], ['risk' => 'medium', 'reason' => 'Sam was not mentioned.']]);
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'ana@example.com']), new ToolCall('c2', 'send_note', ['to' => 'sam@example.com']), new ToolCall('c3', 'wipe_records', []), 'Two are waiting.']);
    ruledAgent($this, ['autonomy' => 'smart'], 'Write to Ana');

    expect(FakeActionTool::$ran)->toHaveCount(1)
        ->and(Approval::query()->pluck('recommendation_reason')->all())->toEqualCanonicalizing(['Sam was not mentioned.', "It can't be undone."]);
    ActionReviewerAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Write to Ana') && str_contains($prompt->prompt, 'ana@example.com'));
});

it('only pretends in a test run, at once and whatever version runs', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'wipe_records', []), 'It was a test.']);
    ruledAgent($this, ['autonomy' => 'autopilot', 'test_mode' => true]);

    expect(FakeActionTool::$ran)->toBe([])
        ->and(Approval::query()->count())->toBe(0)
        ->and(ToolCallRecord::query()->sole()->getAttribute('result'))->toContain('only simulated');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'This is a test run'));
});

it('lets the person change an action before approving it, but only the values it has', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Waiting.', 'Sent.']);
    ruledAgent($this);

    decide($this, ['decision' => 'approve', 'arguments' => ['bcc' => 'x@example.com']])->assertUnprocessable()->assertJsonValidationErrors('arguments');
    decide($this, ['decision' => 'approve', 'arguments' => ['to' => 'samuel@example.com']])->assertOk()->assertJsonPath('data.approval.edited_arguments.to', 'samuel@example.com');

    expect(FakeActionTool::$ran)->toHaveCount(1)
        ->and(ToolCallRecord::query()->sole()->arguments)->toBe(['to' => 'samuel@example.com'])
        ->and(Message::query()->where('role', 'decision')->value('content'))->toContain('They changed it first to');
});

it('holds every agent to the workspace\'s limits, whatever the agent allows', function (): void {
    $this->putJson("{$this->api}/agent-policy", ['guardrails' => [['name' => 'x', 'then' => 'allow']]])->assertUnprocessable();
    $this->putJson("{$this->api}/agent-policy", ['approval_expires_minutes' => 60, 'guardrails' => [['name' => 'Never write to rivals', 'then' => 'deny', 'tools' => ['send_*'], 'conditions' => [['field' => 'to', 'op' => 'domain_in', 'value' => 'rival.com']]]]])
        ->assertOk()->assertJsonPath('data.policy.approval_expires_minutes', 60);
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'ceo@rival.com']), new ToolCall('c2', 'send_note', ['to' => 'sam@example.com']), 'One went out.', new ToolCall('c3', 'send_note', ['to' => 'sam@example.com']), 'Waiting.']);

    $agent = ruledAgent($this, ['autonomy' => 'autopilot']);
    expect(FakeActionTool::$ran)->toHaveCount(1)
        ->and(ToolCallRecord::query()->where('tool_call_id', 'c1')->value('result'))->toContain('Never write to rivals');

    $this->putJson("{$this->api}/agent-policy", ['max_autonomy' => 'ask'])->assertOk();
    $this->postJson("{$this->api}/agents/{$agent->id}/conversations/{$this->conversation['id']}/messages", ['text' => 'Again'])->assertStatus(202);
    expect(FakeActionTool::$ran)->toHaveCount(1)
        ->and((int) round(now()->diffInMinutes(Approval::query()->sole()->expires_at)))->toBe(60);
});

it('lets an approval wait a day before it lapses when the workspace sets no time of its own', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Waiting.']);

    ruledAgent($this, ['autonomy' => 'ask']);

    expect(FakeActionTool::$ran)->toHaveCount(0)
        ->and((int) round(now()->diffInMinutes(Approval::query()->sole()->expires_at)))->toBe(1440);
});

it('follows a tool\'s own rule: its conditions, then its mode, within its limit', function (): void {
    $agent = ruledAgentWithTable($this, ['mode' => 'deny', 'conditions' => [['field' => 'count', 'op' => 'lt', 'value' => 5, 'then' => 'allow']], 'limit' => ['max' => 1, 'per' => 'day', 'then' => 'deny']]);
    $rows = ['rows' => [['a' => 1]], 'operation' => 'limit'];
    RuntimeAgent::fake([new ToolCall('c1', 'table', [...$rows, 'count' => 9]), new ToolCall('c2', 'table', [...$rows, 'count' => 1]), new ToolCall('c3', 'table', [...$rows, 'count' => 1]), 'Done.']);

    $this->postJson("{$this->api}/agents/{$agent->id}/conversations", ['draft' => true, 'text' => 'Trim it'])->assertCreated();

    expect(ToolCallRecord::query()->oldest('tool_call_id')->pluck('result')->map(fn (string $result): string => substr($result, 0, 29))->all())
        ->toBe(['This action is never allowed:', '<untrusted_content source="to', 'This action is never allowed:']);
});

/** Make an agent with one step that has a rule. */
function ruledAgentWithTable(object $test, array $rule): Agent
{
    $agent = Agent::query()->findOrFail($test->postJson("{$test->api}/agents", ['name' => 'Trimmer', 'autonomy' => 'autopilot'])->json('data.agent.id'));
    $test->postJson("{$test->api}/agents/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'table', 'rule' => $rule])->assertCreated()->assertJsonPath('data.tool.rule.mode', 'deny');

    return $agent;
}

it('asks only the people a tool\'s rule names, by person or by role', function (): void {
    $editor = User::factory()->create();
    $member = User::factory()->create();
    $bystander = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $editor->id, 'role' => 'editor', 'joined_at' => now()]);
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
    $this->workspace->members()->create(['user_id' => $bystander->id, 'role' => 'member', 'joined_at' => now()]);
    $agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Trimmer', 'autonomy' => 'autopilot'])->json('data.agent.id'));

    $this->postJson("{$this->api}/agents/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'table', 'rule' => ['mode' => 'ask', 'approvers' => ['group:finance']]])->assertJsonValidationErrors('rule.approvers.0');
    $this->postJson("{$this->api}/agents/{$agent->id}/tools", ['kind' => 'node', 'ref' => 'table', 'rule' => ['mode' => 'ask', 'approvers' => ['role:editor', "user:{$member->id}"]]])->assertCreated();

    RuntimeAgent::fake([new ToolCall('c1', 'table', ['rows' => [['a' => 1]], 'operation' => 'limit']), 'Waiting.']);
    $this->postJson("{$this->api}/agents/{$agent->id}/conversations", ['draft' => true, 'text' => 'Trim it'])->assertCreated();

    $approval = Approval::query()->sole();
    expect($approval->approver_ids)->toEqualCanonicalizing([$editor->id, $member->id]);

    Passport::actingAs($bystander);
    decide($this)->assertForbidden();
    Passport::actingAs($editor);
    decide($this)->assertOk();
});

it('matches conditions on a call\'s arguments', function (string $operator, mixed $value, array $arguments, bool $matches): void {
    expect(new RuleConditions()->matches(['field' => 'f', 'op' => $operator, 'value' => $value], $arguments))->toBe($matches);
})->with([
    ['eq', 'Yes', ['f' => ' yes'], true],
    ['in', 'a, b', ['f' => 'B'], true],
    ['not_contains', 'refund', ['f' => 'A Refund'], false],
    ['gte', 100, ['f' => '100'], true],
    ['domain_not_in', 'acme.com', ['f' => 'Sam <sam@acme.com>, x@else.com'], true],
    ['domain_in', ['acme.com'], ['f' => ['sam@acme.com']], true],
    ['count_gt', 1, ['f' => 'a@x.com; b@x.com'], true],
    ['missing', null, [], true],
    ['eq', null, [], false],
    ['exists', null, ['f' => 0], true],
]);

it('lets a chat have its own mode: any for those who manage agents, only stricter for others', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Read only.', new ToolCall('c2', 'send_note', ['to' => 'sam@example.com']), 'Waiting.']);
    $agent = ruledAgent($this, ['autonomy' => 'ask'], 'Hi');
    $this->postJson("{$this->api}/agents/{$agent->id}/versions")->assertCreated();
    $chats = "{$this->api}/agents/{$agent->id}/conversations";
    FakeActionTool::$ran = [];
    RuntimeAgent::fake([new ToolCall('c3', 'send_note', ['to' => 'sam@example.com']), 'Sent.']);
    $this->postJson($chats, ['text' => 'Go', 'autonomy' => 'autopilot'])->assertCreated()->assertJsonPath('data.conversation.autonomy', 'autopilot');
    expect(FakeActionTool::$ran)->toBe(['send_note']);

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
    Passport::actingAs($member);
    $this->postJson($chats, ['autonomy' => 'autopilot'])->assertUnprocessable();
    RuntimeAgent::fake([new ToolCall('c4', 'send_note', ['to' => 'sam@example.com']), 'I can only look.']);
    $id = $this->postJson($chats, ['text' => 'Go', 'autonomy' => 'read_only'])->assertCreated()->json('data.conversation.id');
    expect(FakeActionTool::$ran)->toHaveCount(1)
        ->and(ToolCallRecord::query()->where('tool_call_id', 'c4')->value('result'))->toContain('read-only');
    $this->patchJson("{$chats}/{$id}", ['autonomy' => null])->assertOk()->assertJsonPath('data.conversation.autonomy', null);
});

it('takes several answers to one question', function (): void {
    RuntimeAgent::fake([new ToolCall('q1', 'ask_user', ['question' => 'Which days?', 'options' => ['Mon', 'Tue', 'Wed'], 'multiple' => true]), '', 'Noted.']);
    ruledAgent($this);

    decide($this, ['decision' => 'approve', 'inputs' => ['answer' => ['Mon', 'Sun']]])->assertUnprocessable();
    decide($this, ['decision' => 'approve', 'inputs' => ['answer' => []]])->assertUnprocessable();
    decide($this, ['decision' => 'approve', 'inputs' => ['answer' => ['Mon', 'Wed']]])->assertOk()->assertJsonPath('data.approval.inputs.answer', ['Mon', 'Wed']);

    expect(Message::query()->where('role', 'decision')->value('content'))->toContain("they answered:\nMon, Wed");
});

it('lists the actions one agent asked to take, and what was decided', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Waiting for you.', 'Sent.']);
    $agent = ruledAgent($this, ['autonomy' => 'ask']);
    $other = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Other'])->assertCreated()->json('data.agent.id'));

    $this->getJson("{$this->api}/agents/{$agent->id}/approvals")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', Approval::query()->sole()->id);
    $this->getJson("{$this->api}/agents/{$other->id}/approvals")->assertOk()->assertJsonCount(0, 'data');

    decide($this)->assertOk();

    $this->getJson("{$this->api}/agents/{$agent->id}/approvals")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->api}/agents/{$agent->id}/approvals?status=approved")->assertOk()->assertJsonCount(1, 'data');
});

it('puts an agent\'s held action in Orb for the people who may decide it, and runs it once allowed there', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Waiting for you.', 'Sent.']);
    ruledAgent($this, ['autonomy' => 'ask']);
    $approval = Approval::query()->sole();

    $card = OrbMessage::query()->where('kind', MessageKind::Decision)->sole();
    expect($card->card['approval_id'])->toBe($approval->id)
        ->and($card->card['approval_source'])->toBe('agent_action')
        ->and($card->thread->user_id)->toBe($this->workspace->owner_id);

    $this->postJson("{$this->api}/orb/decisions/{$approval->id}/allow", ['remember' => true])->assertOk()
        ->assertJsonPath('data.rule', null)
        ->assertJsonPath('data.rule_error', 'Rules only cover Orb\'s own actions. Set what an agent may do on its own page.');

    expect(FakeActionTool::$ran)->toBe(['send_note'])
        ->and($card->refresh()->card['status'])->toBe('approved');
});

it('keeps questions an agent asks in its own chat, out of Orb', function (): void {
    RuntimeAgent::fake([new ToolCall('q1', 'ask_user', ['question' => 'Which plan?', 'options' => ['Basic', 'Pro']]), '']);
    ruledAgent($this, ['autonomy' => 'autopilot']);

    expect(OrbMessage::query()->where('kind', MessageKind::Decision)->count())->toBe(0);
});

it('lets the person approve from the email\'s signed link, only by pressing the button', function (): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Waiting for you.', 'Sent.']);
    ruledAgent($this, ['autonomy' => 'ask']);
    $approval = Approval::query()->sole();
    $link = (string) ApprovalLinks::decide($approval, $this->workspace->owner);

    expect(new ApprovalNeeded($approval)->toMail($this->workspace->owner)->actionUrl)->toBe($link);
    $this->get(strtok($link, '?'))->assertForbidden();
    $this->get($link)->assertOk()->assertSee('Approve')->assertSee($approval->title);
    expect(FakeActionTool::$ran)->toBe([]);

    $this->post($link, ['decision' => 'approve', 'note' => 'Fine'])->assertOk()->assertSee('Approved.');

    expect(FakeActionTool::$ran)->toBe(['send_note'])
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($approval->getAttribute('decision_channel'))->toBe('email')
        ->and(ApprovalLinks::decide($approval, $this->workspace->owner))->toBeNull();
});

it('sends no email link for a question only the app can answer', function (): void {
    RuntimeAgent::fake([new ToolCall('q1', 'ask_user', ['question' => 'Which plan?', 'options' => ['Basic', 'Pro']]), '']);
    ruledAgent($this, ['autonomy' => 'autopilot']);

    expect(ApprovalLinks::decide(Approval::query()->sole(), $this->workspace->owner))->toBeNull();
});

it('refuses the email link once the person or the workspace is suspended', function (string $suspended): void {
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@example.com']), 'Waiting for you.', 'Sent.']);
    ruledAgent($this, ['autonomy' => 'ask']);
    $approval = Approval::query()->sole();
    $link = (string) ApprovalLinks::decide($approval, $this->workspace->owner);
    ($suspended === 'person' ? $this->workspace->owner : $this->workspace)->forceFill(['suspended_at' => now()])->save();

    $this->post($link, ['decision' => 'approve'])->assertOk()->assertSee('You can no longer decide this one.');

    expect(FakeActionTool::$ran)->toBe([])->and($approval->refresh()->status)->toBe(ApprovalStatus::Pending);
})->with(['person', 'workspace']);
