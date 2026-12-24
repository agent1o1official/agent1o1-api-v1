<?php

declare(strict_types=1);

use App\Actions\Orb\RunTask;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\RuleEffect;
use App\Enums\Orb\ThreadKind;
use App\Enums\Runtime\TurnStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Orb\Message;
use App\Models\Orb\Rule;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [
                new FakeActionTool('send_note'),
                new FakeActionTool('save_draft', ActionEffect::Write),
                new FakeActionTool('bank_transfer_funds'),
                new FakeActionTool('stripe_create_payment', ActionEffect::Write),
            ];
        }
    });
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
});

it('shows a decision card with the recommendation, keeps working while it waits, and runs the action once on Allow once', function (): void {
    RuntimeAgent::fake([
        new ToolCall('call_1', 'save_draft', []),
        new ToolCall('call_2', 'send_note', ['to' => 'sam@acme.com', '_recommendation' => 'Sam asked for it this morning.']),
        'I saved the draft; sending it to Sam is waiting for you.',
        'Here is the agenda.',
        'Sent the note to Sam.',
    ]);

    $this->postJson("{$this->base}/messages", ['text' => 'Draft the note and send it to Sam'])->assertCreated();

    expect(FakeActionTool::$ran)->toBe(['save_draft'])
        ->and(Turn::query()->sole()->status)->toBe(TurnStatus::Completed);

    $card = Message::query()->where('kind', MessageKind::Decision)->sole();
    expect($card->card)->toMatchArray(['action' => 'send_note', 'status' => 'pending', 'destination' => 'sam@acme.com', 'recipients' => ['sam@acme.com'], 'recommendation' => 'approve', 'recommendation_reason' => 'Sam asked for it this morning.']);

    $this->postJson("{$this->base}/messages", ['text' => 'Meanwhile, what is the agenda?'])->assertCreated();
    $approval = Approval::query()->sole();
    expect($approval->status)->toBe(ApprovalStatus::Pending);
    $this->getJson("{$this->base}/decisions")->assertOk()->assertJsonCount(1, 'data.decisions');

    $this->postJson("{$this->base}/decisions/{$approval->id}/allow")->assertOk()->assertJsonPath('data.rule', null);

    expect(FakeActionTool::$ran)->toBe(['save_draft', 'send_note'])
        ->and($card->refresh()->card['status'] ?? null)->toBe('approved')
        ->and(Thread::query()->where('kind', ThreadKind::Main)->sole()->messages()->where('role', 'orb')->where('kind', 'text')->latest('id')->pluck('content'))->toContain('Sent the note to Sam.');
    $this->postJson("{$this->base}/decisions/{$approval->id}/decline")->assertConflict();
});

it('saves a rule from Allow once so the same action runs without asking next time, but only where the rule reaches', function (): void {
    RuntimeAgent::fake([
        new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com']), 'Waiting on you.', 'Sent.',
        new ToolCall('call_2', 'send_note', ['to' => 'sam@acme.com']), 'Sent again, as your rule allows.',
        new ToolCall('call_3', 'send_note', ['to' => 'eve@other.com']), 'That one needs you.',
    ]);

    $this->postJson("{$this->base}/messages", ['text' => 'Send Sam the note'])->assertCreated();
    $this->postJson("{$this->base}/decisions/".Approval::query()->sole()->id.'/allow', ['remember' => true])->assertOk()->assertJsonPath('data.rule.tool', 'send_note');

    $this->postJson("{$this->base}/messages", ['text' => 'Send Sam another'])->assertCreated();
    expect(FakeActionTool::$ran)->toBe(['send_note', 'send_note'])->and(Approval::query()->count())->toBe(1);

    $this->postJson("{$this->base}/messages", ['text' => 'Send Eve one'])->assertCreated();
    expect(FakeActionTool::$ran)->toHaveCount(2)->and(Approval::query()->count())->toBe(2);
    RuntimeAgent::assertPrompted(fn ($prompt): bool => str_contains($prompt->agent->instructions(), 'rules for what you may do without asking'));
});

it('offers to always allow an action the member keeps allowing for the same person', function (): void {
    $send = fn (int $id, string $to = 'sam@acme.com', string $text = 'Hello'): array => [new ToolCall("call_{$id}", 'send_note', ['to' => $to, 'text' => $text]), 'Waiting on you.'];
    RuntimeAgent::fake([
        ...$send(1), 'Sent.', ...$send(2), 'Sent.', ...$send(3), 'Sent.',
        ...$send(4, 'eve@other.com'), ...$send(5, text: 'Your diagnosis is in.'), ...$send(6), 'Sent.',
        new ToolCall('call_7', 'send_note', ['to' => 'sam@acme.com', 'text' => 'Hello']), 'Sent.',
    ]);
    $ask = function (): Message {
        $this->travel(1)->minutes();
        $this->postJson("{$this->base}/messages", ['text' => 'Send the note'])->assertCreated();

        return Message::query()->where('kind', MessageKind::Decision)->latest()->latest('id')->firstOrFail();
    };

    foreach (range(1, 3) as $ignored) {
        $card = $ask();
        expect($card->card['rule_offer'])->toBeNull();
        $this->postJson("{$this->base}/decisions/{$card->card['approval_id']}/allow")->assertOk();
    }

    expect($ask()->card['rule_offer'])->toBeNull()
        ->and($ask()->card['rule_offer'])->toBeNull();

    $offered = $ask();
    expect($offered->card['rule_offer'])->toBe(['times' => 3, 'question' => 'You allowed this the last 3 times. Always allow it?']);

    foreach (range(1, 2) as $ignored) {
        $this->postJson("{$this->base}/decisions/{$offered->card['approval_id']}/allow", ['remember' => true])->assertOk()->assertJsonPath('data.rule.recipients', ['sam@acme.com']);
    }

    expect(Rule::query()->count())->toBe(1);
    $ask();
    expect(Approval::query()->count())->toBe(6)->and(FakeActionTool::$ran)->toHaveCount(5);
});

it('makes no offer after a decline or a change, for payments, or when offers are off', function (string $tool, array $last, int $after): void {
    config()->set('orb.offer_rule_after', $after);
    $past = fn (int $minutesAgo, array $values = []) => new Approval(['workspace_id' => $this->workspace->id, 'source' => 'orb_action', 'title' => 'Past', 'destination' => 'sam@acme.com', 'recipients' => ['Sam@acme.com'], 'payload' => ['tool' => $tool], 'approver_ids' => [$this->workspace->owner_id], 'requested_at' => now()])
        ->forceFill(['status' => ApprovalStatus::Approved, 'decided_by' => $this->workspace->owner_id, 'decided_at' => now()->subMinutes($minutesAgo), ...$values])->save();
    array_map($past, [5, 4, 3]);
    $past(1, $last);
    RuntimeAgent::fake([new ToolCall('call_1', $tool, ['to' => 'sam@acme.com']), 'Waiting on you.']);

    $this->postJson("{$this->base}/messages", ['text' => 'Do it'])->assertCreated();

    expect(Message::query()->where('kind', MessageKind::Decision)->sole()->card['rule_offer'])->toBeNull();
})->with([
    'declined last time' => ['send_note', ['status' => ApprovalStatus::Rejected], 3],
    'changed last time' => ['send_note', ['edited_arguments' => ['text' => 'Hi']], 3],
    'a payment' => ['stripe_create_payment', [], 3],
    'offers off' => ['send_note', [], 0],
]);

it('follows a member\'s rules that say never or always ask, and their instructions for every chat', function (): void {
    $this->postJson("{$this->base}/rules", ['tool' => 'send_note', 'effect' => 'deny', 'description' => 'Never send notes'])->assertCreated()->assertJsonPath('data.rule.effect', 'deny');
    $this->postJson("{$this->base}/rules", ['tool' => 'save_draft', 'effect' => 'ask', 'description' => 'Check drafts with me'])->assertCreated();
    $this->postJson("{$this->base}/rules", ['tool' => 'stripe_create_payment', 'effect' => 'deny', 'description' => 'No payments'])->assertCreated();
    $this->putJson("{$this->base}/settings/instructions", ['custom_instructions' => 'Answer in British English.'])->assertOk()->assertJsonPath('data.custom_instructions', 'Answer in British English.');
    $this->getJson("{$this->base}/settings/instructions")->assertOk()->assertJsonPath('data.custom_instructions', 'Answer in British English.');
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'sam@acme.com']), new ToolCall('c2', 'save_draft', []), 'One refused, one waiting.']);

    $this->postJson("{$this->base}/messages", ['text' => 'Send Sam a note and save a draft'])->assertCreated();

    expect(FakeActionTool::$ran)->toBe([])
        ->and(Approval::query()->sole()->payload['tool'])->toBe('save_draft');
    RuntimeAgent::assertPrompted(fn ($prompt): bool => str_contains($prompt->agent->instructions(), 'Answer in British English.') && str_contains($prompt->agent->instructions(), 'never wants you to:'));
});

it('lets a decision nobody answers run out after a day', function (): void {
    $this->freezeSecond();
    RuntimeAgent::fake([new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com']), 'Sending it to Sam is waiting for you.']);

    $this->postJson("{$this->base}/messages", ['text' => 'Send the note to Sam'])->assertCreated();
    $approval = Approval::query()->sole();
    expect($approval->expires_at?->isSameMinute(now()->addDay()))->toBeTrue();

    $this->travel(25)->hours();
    $this->artisan('approvals:expire')->assertSuccessful();

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Expired)
        ->and(Message::query()->where('kind', MessageKind::Decision)->sole()->card['status'] ?? null)->not->toBe('pending')
        ->and(FakeActionTool::$ran)->toBe([]);
});

it('never moves money, always asks about payments, and refuses rules that would cover them', function (): void {
    RuntimeAgent::fake([
        new ToolCall('call_1', 'bank_transfer_funds', ['to' => 'savings']),
        new ToolCall('call_2', 'stripe_create_payment', []),
        'I can\'t move money; the payment is waiting for you.',
    ]);

    $this->postJson("{$this->base}/messages", ['text' => 'Move 500 to savings and pay the invoice'])->assertCreated();

    expect(FakeActionTool::$ran)->toBe([])
        ->and(Approval::query()->sole()->payload['tool'] ?? null)->toBe('stripe_create_payment')
        ->and(Approval::query()->sole()->recommendation_reason)->toBe('Payments always need your decision.');

    $this->postJson("{$this->base}/rules", ['tool' => 'stripe_create_payment', 'description' => 'Pay invoices'])->assertUnprocessable();
    $this->postJson("{$this->base}/rules", ['tool' => 'add_rule', 'description' => 'Add rules'])->assertUnprocessable();
    $this->postJson("{$this->base}/decisions/".Approval::query()->sole()->id.'/allow', ['remember' => true])->assertOk()
        ->assertJsonPath('data.rule', null)
        ->assertJsonPath('data.rule_error', 'Rules never cover payments.');
});

it('puts a scheduled task\'s decision in the main thread and clears its needs-input flag once declined', function (): void {
    RuntimeAgent::fake([new ToolCall('call_1', 'send_note', ['to' => 'team@acme.com']), 'Waiting on you.', 'Okay, not sending it.']);
    $task = Task::query()->findOrFail($this->postJson("{$this->base}/tasks", ['title' => 'Weekly update', 'instructions' => 'Send the team the weekly update'])->json('data.task.id'));

    resolve(RunTask::class)->handle($task, 'schedule', [], 'Do it now.');

    $card = Message::query()->where('kind', MessageKind::Decision)->sole();
    expect($card->thread->kind)->toBe(ThreadKind::Main)
        ->and($card->card['task_id'] ?? null)->toBe($task->id)
        ->and($task->refresh()->needs_input)->toBeTrue();

    $this->postJson("{$this->base}/decisions/".Approval::query()->sole()->id.'/decline', ['note' => 'Not this week'])->assertOk();

    expect($card->refresh()->card['status'] ?? null)->toBe('rejected')
        ->and($task->refresh()->needs_input)->toBeFalse()
        ->and(FakeActionTool::$ran)->toBe([]);
});

it('saves a rule asked for in chat only after the member allows it, and lets them manage their rules', function (): void {
    RuntimeAgent::fake([new ToolCall('call_1', 'add_rule', ['tool' => 'send_note', 'description' => 'Send notes to my team', 'recipients' => ['@acme.com']]), 'Asked you to confirm.', 'Rule saved.']);

    $this->postJson("{$this->base}/messages", ['text' => 'You can always send notes to my team'])->assertCreated();
    expect(Rule::query()->count())->toBe(0);

    $this->postJson("{$this->base}/decisions/".Approval::query()->sole()->id.'/allow')->assertOk();
    $rule = Rule::query()->sole();
    expect($rule->recipients)->toBe(['@acme.com'])
        ->and($rule->covers(null, ['kim@acme.com']))->toBeTrue()
        ->and($rule->covers(null, ['kim@acme.com', 'x@evil.com']))->toBeFalse();

    $this->getJson("{$this->base}/rules")->assertOk()->assertJsonPath('data.rules.0.description', 'Send notes to my team');
    $this->patchJson("{$this->base}/rules/{$rule->id}", ['enabled' => false])->assertOk()->assertJsonPath('data.rule.enabled', false);
    $this->deleteJson("{$this->base}/rules/{$rule->id}")->assertNoContent();
});

it('lets a limited rule run only what it can check, and stop whatever it might cover', function (): void {
    $allow = new Rule(['effect' => RuleEffect::Allow, 'recipients' => ['@acme.com']]);
    $deny = new Rule(['effect' => RuleEffect::Deny, 'recipients' => ['x@evil.com']]);

    expect($allow->covers(null, []))->toBeFalse()
        ->and($deny->covers(null, []))->toBeTrue()
        ->and($deny->covers(null, ['kim@acme.com', 'x@evil.com']))->toBeTrue()
        ->and($deny->covers(null, ['kim@acme.com']))->toBeFalse();
});
