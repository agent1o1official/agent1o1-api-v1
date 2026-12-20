<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\CreditGrantSource;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\Plan;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Workspaces\Workspace;
use App\Notifications\Admin\SecurityAlert;
use App\Services\Billing\Referrals\ReferralCodes;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    Plan::factory()->free()->create();
    $this->admin = superAdmin(SuperAdminRole::Owner);
    $this->headers = superAdminHeaders($this->admin);
    $this->base = '/api/super-admin/v1/referrals';
});

it('builds a programme, approves and takes back its rewards, and rejects and restores a referral', function (): void {
    $program = $this->postJson("{$this->base}/programs", ['name' => 'Launch', 'is_active' => true, 'manual_approval' => true], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("{$this->base}/programs/{$program}/rules", ['name' => 'Bad', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits'], $this->headers)->assertUnprocessable();
    $this->postJson("{$this->base}/programs/{$program}/rules", ['name' => 'Join', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 400], $this->headers)->assertCreated();

    $referrer = Workspace::factory()->create()->owner->refresh();
    $referral = resolve(Referrals::class)->claim(User::factory()->create(['email' => 'new@person-studio.test'])->refresh(), resolve(ReferralCodes::class)->for($referrer)->refresh()->code);
    resolve(Referrals::class)->advanceAll();
    $reward = ReferralReward::query()->sole();
    expect($reward->status->value)->toBe('awaiting_approval');

    $this->postJson("{$this->base}/rewards/{$reward->id}/approve", stepUp($this->admin), $this->headers)->assertOk()->assertJsonPath('data.status', 'granted');
    $this->travel(1)->minutes();
    $this->postJson("{$this->base}/rewards/{$reward->id}/approve", stepUp($this->admin), $this->headers)->assertConflict();
    expect(CreditGrant::query()->where('source', CreditGrantSource::Referral)->sole()->amount)->toBe(400);

    $this->deleteJson("{$this->base}/programs/{$program}", ['reason' => 'Clearing out old ones'], $this->headers)->assertConflict();
    $this->postJson("{$this->base}/{$referral->id}/reject", ['reason' => 'Looks like the same person'], $this->headers)->assertOk()->assertJsonPath('data.status', 'rejected');
    expect($reward->refresh()->status->value)->toBe('revoked');
    $this->postJson("{$this->base}/{$referral->id}/restore", ['reason' => 'They were two people'], $this->headers)->assertOk()->assertJsonPath('data.status', 'verified');

    $this->getJson($this->base, $this->headers)->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson("{$this->base}/rewards?status=revoked", $this->headers)->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson("{$this->base}/programs", $this->headers)->assertOk()->assertJsonPath('data.live', $program)->assertJsonPath('data.programs.0.results.joined', 1);
    expect(SuperAdminAuditLog::query()->where('action', 'like', 'referrals.%')->count())->toBe(5);
});

it('gives plan time or trial days by hand into a workspace the person belongs to, and refuses one they do not', function (): void {
    $member = Workspace::factory()->create()->owner;
    $team = Workspace::factory()->create();
    $team->members()->create(['user_id' => $member->id, 'role' => 'editor']);
    $stranger = Workspace::factory()->create();
    $pro = Plan::factory()->create(['slug' => 'pro', 'tier' => 3]);

    $this->postJson("{$this->base}/rewards", stepUp($this->admin, ['user_id' => $member->id, 'workspace_id' => $stranger->id, 'credits' => 100]), [...$this->headers, 'Idempotency-Key' => 'manual-stranger'])
        ->assertJsonValidationErrors('workspace_id');
    $this->postJson("{$this->base}/rewards", stepUp($this->admin, ['user_id' => $member->id, 'reward_type' => 'plan_time', 'plan_id' => $pro->id]), [...$this->headers, 'Idempotency-Key' => 'manual-no-days'])
        ->assertJsonValidationErrors('duration_days');

    $this->postJson("{$this->base}/rewards", stepUp($this->admin, ['user_id' => $member->id, 'workspace_id' => $team->id, 'reward_type' => 'plan_time', 'plan_id' => $pro->id, 'duration_days' => 30]), [...$this->headers, 'Idempotency-Key' => 'manual-plan'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'granted')
        ->assertJsonPath('data.workspace_id', $team->id)
        ->assertJsonPath('data.days', 30);
    expect($team->fresh()?->currentPlan()?->id)->toBe($pro->id);

    $this->postJson("{$this->base}/rewards", stepUp($this->admin, ['user_id' => $member->id, 'reward_type' => 'trial_days', 'trial_days' => 7]), [...$this->headers, 'Idempotency-Key' => 'manual-trial'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'granted')
        ->assertJsonPath('data.reward', 'trial_days')
        ->assertJsonPath('data.days', 7);
});

it('gives credits by hand only with a step-up, and shuts out roles without the ability', function (): void {
    $member = Workspace::factory()->create()->owner;
    $headers = [...$this->headers, 'Idempotency-Key' => 'referral-manual-reward-1'];

    $this->postJson("{$this->base}/rewards", ['user_id' => $member->id, 'credits' => 100, 'reason' => 'Thanks for the help'], $headers)->assertStatus(422);
    $this->postJson("{$this->base}/rewards", stepUp($this->admin, ['user_id' => $member->id, 'credits' => 100]), [...$headers, 'Idempotency-Key' => 'referral-manual-reward-2'])->assertCreated()->assertJsonPath('data.status', 'granted');

    $this->app['auth']->forgetGuards();
    $this->getJson($this->base, superAdminHeaders(superAdmin(SuperAdminRole::Viewer)))->assertForbidden();
});

it('blocks email domains and tries a programme without anyone joining', function (): void {
    $id = $this->postJson("{$this->base}/blocked-domains", ['domain' => 'Someone@Farm.test', 'reason' => 'Fake sign-ups'], $this->headers)->assertCreated()->assertJsonPath('data.domain', 'farm.test')->json('data.id');
    $this->postJson("{$this->base}/blocked-domains", ['domain' => 'farm.test'], $this->headers)->assertUnprocessable();
    $this->deleteJson("{$this->base}/blocked-domains/{$id}", [], $this->headers)->assertNoContent();
    $this->getJson("{$this->base}/blocked-domains", $this->headers)->assertOk()->assertJsonCount(0, 'data.domains');

    $program = $this->postJson("{$this->base}/programs", ['name' => 'Launch', 'is_active' => false, 'monthly_credit_cap' => 500, 'hold_days' => 7], $this->headers)->assertCreated()->json('data.id');
    foreach ([['name' => 'Ten', 'trigger' => 'milestone', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 400, 'milestone' => 10], ['name' => 'Pays', 'trigger' => 'first_payment', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 400]] as $rule) {
        $this->postJson("{$this->base}/programs/{$program}/rules", $rule, $this->headers)->assertCreated();
    }
    $this->postJson("{$this->base}/programs/{$program}/rules", ['name' => 'Money', 'trigger' => 'repeat_payment', 'recipient' => 'referrer', 'reward' => 'invoice_credit'], $this->headers)->assertUnprocessable();

    $this->postJson("{$this->base}/programs/{$program}/simulate", ['trigger' => 'milestone', 'paying_referrals' => 3], $this->headers)->assertOk()->assertJsonPath('data.results.0.why_not', 'Needs 10 paying people.');
    $this->postJson("{$this->base}/programs/{$program}/simulate", ['trigger' => 'first_payment', 'credits_this_month' => 300], $this->headers)->assertOk()
        ->assertJsonPath('data.results.0.applies', true)->assertJsonPath('data.results.0.credits', 200)->assertJsonPath('data.results.0.given_after_days', 7);
    expect(ReferralReward::query()->count())->toBe(0);
});

it('changes and switches off someone\'s code, and copies a programme with its rules', function (): void {
    $member = Workspace::factory()->create()->owner->refresh();
    $taken = resolve(ReferralCodes::class)->for(User::factory()->create())->refresh()->code;
    $code = resolve(ReferralCodes::class)->for($member)->refresh();

    $this->getJson("{$this->base}/codes?search=".urlencode($member->email), $this->headers)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $code->id);
    $this->patchJson("{$this->base}/codes/{$code->id}", ['code' => $taken, 'reason' => 'They asked for it'], $this->headers)->assertStatus(422);
    $this->patchJson("{$this->base}/codes/{$code->id}", ['code' => 'ravi-2026', 'is_active' => false, 'reason' => 'They asked for it'], $this->headers)->assertOk()->assertJsonPath('data.code', 'RAVI-2026');
    $this->patchJson("{$this->base}/codes/{$code->id}", ['max_uses' => 50, 'rule_multiplier' => 1.5, 'expires_at' => now()->addMonth()->toIso8601String(), 'reason' => 'Partner deal'], $this->headers)->assertOk()->assertJsonPath('data.max_uses', 50)->assertJsonPath('data.rule_multiplier', '1.50');
    expect(resolve(ReferralCodes::class)->find('ravi-2026'))->toBeNull();

    $program = $this->postJson("{$this->base}/programs", ['name' => 'Launch', 'is_active' => true, 'hold_days' => 3], $this->headers)->json('data.id');
    $this->postJson("{$this->base}/programs/{$program}/rules", ['name' => 'Join', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 400], $this->headers)->assertCreated();
    $this->postJson("{$this->base}/programs/{$program}/duplicate", [], $this->headers)->assertCreated()
        ->assertJsonPath('data.name', 'Launch (copy)')->assertJsonPath('data.is_active', false)->assertJsonPath('data.hold_days', 3)->assertJsonPath('data.rules.0.credits', 400);
    $this->getJson("{$this->base}/programs", $this->headers)->assertJsonPath('data.live', $program)->assertJsonCount(2, 'data.programs');
});

it('shows how referrals do across programmes, with who brought the most paying people', function (): void {
    $program = $this->postJson("{$this->base}/programs", ['name' => 'Launch', 'is_active' => true, 'hold_days' => 0], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("{$this->base}/programs/{$program}/rules", ['name' => 'Join', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 300], $this->headers)->assertCreated();
    $referrer = Workspace::factory()->create()->owner->refresh();
    $code = resolve(ReferralCodes::class)->for($referrer)->refresh()->code;
    $first = resolve(Referrals::class)->claim(User::factory()->create(['email' => 'one@studio-one.test'])->refresh(), $code);
    resolve(Referrals::class)->claim(User::factory()->create(['email' => 'two@studio-two.test'])->refresh(), $code);
    resolve(Referrals::class)->advanceAll();
    $first->update(['status' => 'converted', 'converted_at' => now()]);

    $this->getJson("{$this->base}/stats?days=30", $this->headers)->assertOk()
        ->assertJsonPath('data.signups', 2)->assertJsonPath('data.conversion_rate', 0.5)
        ->assertJsonPath('data.credits_given', 600)
        ->assertJsonPath('data.top_referrers.0.user_id', $referrer->id)->assertJsonPath('data.top_referrers.0.converted', 1);
});

it('tells the operators about rewards awaiting approval, and nothing on a quiet day', function (): void {
    config(['super_admin_alerts.recipients.mail' => ['ops@example.com']]);
    $this->artisan('super-admin:referrals-digest')->assertSuccessful();
    Notification::assertNothingSent();

    $program = $this->postJson("{$this->base}/programs", ['name' => 'Launch', 'is_active' => true, 'manual_approval' => true], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("{$this->base}/programs/{$program}/rules", ['name' => 'Join', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 100], $this->headers)->assertCreated();
    $referrer = Workspace::factory()->create()->owner->refresh();
    resolve(Referrals::class)->claim(User::factory()->create(['email' => 'new@other-studio.test'])->refresh(), resolve(ReferralCodes::class)->for($referrer)->refresh()->code);
    resolve(Referrals::class)->advanceAll();

    $this->artisan('super-admin:referrals-digest')->assertSuccessful();
    Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $alert): bool => $alert->event === 'referrals_digest' && $alert->context['Rewards awaiting approval'] === '1');
});

it('runs the default programme while it is live, keeps one default at most, and copies are never the default', function (): void {
    $older = $this->postJson("{$this->base}/programs", ['name' => 'Evergreen', 'is_active' => true, 'is_default' => true], $this->headers)->assertCreated()->json('data.id');
    $this->travel(1)->minutes();
    $newer = $this->postJson("{$this->base}/programs", ['name' => 'Summer', 'is_active' => true], $this->headers)->assertCreated()->json('data.id');

    $this->getJson("{$this->base}/programs", $this->headers)->assertJsonPath('data.live', $older);

    $this->patchJson("{$this->base}/programs/{$newer}", ['is_default' => true], $this->headers)->assertOk();
    expect(ReferralProgram::query()->where('is_default', true)->pluck('id')->all())->toBe([$newer]);

    $copy = $this->postJson("{$this->base}/programs/{$newer}/duplicate", [], $this->headers)->assertCreated()->json('data.id');
    expect(ReferralProgram::query()->findOrFail($copy)->is_default)->toBeFalse();

    $this->patchJson("{$this->base}/programs/{$newer}", ['is_active' => false], $this->headers)->assertOk();
    $this->getJson("{$this->base}/programs", $this->headers)->assertJsonPath('data.live', $older);
});

it('counts link visits by day for the stats', function (): void {
    $this->postJson("{$this->base}/programs", ['name' => 'Launch', 'is_active' => true], $this->headers)->assertCreated();
    $code = resolve(ReferralCodes::class)->for(Workspace::factory()->create()->owner->refresh())->refresh()->code;

    $this->travelTo(now()->subDay());
    $this->postJson('/api/v1/referrals/visits', ['code' => $code])->assertOk();
    $this->travelBack();
    $this->postJson('/api/v1/referrals/visits', ['code' => $code])->assertOk();
    $this->postJson('/api/v1/referrals/visits', ['code' => $code])->assertOk();

    $this->getJson("{$this->base}/stats?days=7", $this->headers)->assertOk()
        ->assertJsonPath('data.visits', 3)->assertJsonPath('data.visits_all_time', 3)
        ->assertJsonPath('data.visits_by_day', [['day' => today()->subDay()->toDateString(), 'visits' => 1], ['day' => today()->toDateString(), 'visits' => 2]]);
});

it('shows a programme with its rules in order, reorders and switches them, and makes it the default', function (): void {
    $program = ReferralProgram::query()->create(['name' => 'Spring', 'is_active' => true]);
    $first = $program->rules()->create(['name' => 'First', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 100, 'sort_order' => 0]);
    $second = $program->rules()->create(['name' => 'Second', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 200, 'sort_order' => 1]);
    $other = ReferralProgram::query()->create(['name' => 'Old', 'is_default' => true]);

    $this->postJson("{$this->base}/programs/{$program->id}/rules/reorder", ['rule_ids' => [$second->id]], $this->headers)->assertUnprocessable();
    $this->postJson("{$this->base}/programs/{$program->id}/rules/reorder", ['rule_ids' => [$second->id, $first->id]], $this->headers)->assertOk();
    $this->postJson("{$this->base}/rules/{$first->id}/toggle", [], $this->headers)->assertOk()->assertJsonPath('data.is_active', false);
    $this->getJson("{$this->base}/programs/{$program->id}", $this->headers)->assertOk()
        ->assertJsonPath('data.rules.0.name', 'Second')->assertJsonPath('data.rules.1.is_active', false)->assertJsonPath('data.results.joined', 0);

    $this->postJson("{$this->base}/programs/{$program->id}/make-default", ['reason' => 'Spring is the new default'], $this->headers)->assertOk()->assertJsonPath('data.is_default', true);
    expect($other->refresh()->is_default)->toBeFalse();
});

it('shows one referral and gives a held reward now', function (): void {
    $program = ReferralProgram::query()->create(['name' => 'Launch', 'is_active' => true, 'hold_days' => 30]);
    $program->rules()->create(['name' => 'Join', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 300]);
    $referrer = Workspace::factory()->create()->owner->refresh();
    $referral = resolve(Referrals::class)->claim(User::factory()->create(['email' => 'new@person-studio.test'])->refresh(), resolve(ReferralCodes::class)->for($referrer)->refresh()->code);
    resolve(Referrals::class)->advanceAll();
    $reward = ReferralReward::query()->sole();

    $this->getJson("{$this->base}/{$referral->id}", $this->headers)->assertOk()->assertJsonPath('data.program.name', 'Launch')->assertJsonPath('data.rewards.0.status', 'held');
    $this->postJson("{$this->base}/rewards/{$reward->id}/grant-now", stepUp($this->admin), $this->headers)->assertOk()->assertJsonPath('data.status', 'granted');
});
