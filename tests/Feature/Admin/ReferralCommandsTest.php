<?php

declare(strict_types=1);

use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralRule;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Referrals\ReferralCodes;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Bring one person in through a referrer's link, with a rule that gives credits once approved. */
function referralAwaitingApproval(): Referral
{
    $program = ReferralProgram::query()->create(['name' => 'Launch', 'is_active' => true, 'manual_approval' => true]);
    $program->rules()->create(['name' => 'Join', 'trigger' => 'verified', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 400]);
    $referrer = Workspace::factory()->create()->owner->refresh();
    $referral = resolve(Referrals::class)->claim(User::factory()->create(['email' => 'new@person-studio.test'])->refresh(), resolve(ReferralCodes::class)->for($referrer)->refresh()->code);
    resolve(Referrals::class)->advanceAll();

    return $referral?->refresh() ?? throw new RuntimeException('Nobody joined.');
}

it('makes, changes, copies and deletes a programme, logged as the command line', function (): void {
    $plan = Plan::factory()->create(['slug' => 'pro']);

    $this->artisan('referrals:program', ['action' => 'create', '--set' => ['name=Launch', 'is_active=true', 'hold_days=7', 'referrer_plan_ids=pro']])->assertSuccessful();
    $program = ReferralProgram::query()->sole();
    expect($program->hold_days)->toBe(7)->and($program->is_active)->toBeTrue()->and($program->getAttribute('referrer_plan_ids'))->toBe([$plan->id]);

    $this->artisan('referrals:program', ['action' => 'update', 'program' => 'Launch', '--set' => ['monthly_credit_cap=500']])->assertSuccessful();
    $this->artisan('referrals:program', ['action' => 'default', 'program' => substr($program->id, -8)])->assertSuccessful();
    $this->artisan('referrals:program', ['action' => 'copy', 'program' => $program->id])->assertSuccessful();
    expect($program->refresh()->getAttribute('monthly_credit_cap'))->toBe(500)->and($program->is_default)->toBeTrue();

    $this->artisan('referrals:program', ['action' => 'show', 'program' => 'Launch'])->expectsOutputToContain('Launch')->assertSuccessful();
    $this->artisan('referrals:program', ['action' => 'list'])->expectsOutputToContain('Launch (copy)')->assertSuccessful();
    $this->artisan('referrals:program', ['action' => 'delete', 'program' => 'Launch (copy)', '--force' => true])->assertSuccessful();

    expect(ReferralProgram::query()->count())->toBe(1)
        ->and(SuperAdminAuditLog::query()->where('action', 'referrals.program.created')->sole()->actor_label)->toStartWith('cli:');
});

it('refuses settings the admin panel would refuse, and ones it does not know', function (string $setting, string $message): void {
    $this->artisan('referrals:program', ['action' => 'create', '--set' => ['name=Launch', $setting]])->expectsOutputToContain($message)->assertFailed();
    expect(ReferralProgram::query()->count())->toBe(0);
})->with([
    'a bad value' => ['hold_days=-1', 'hold_days'],
    'an unknown setting' => ['hold_dayz=3', 'Unknown: hold_dayz.'],
    'no value' => ['hold_days', 'key=value'],
]);

it('adds, changes, switches, moves and deletes rules', function (): void {
    Plan::factory()->create(['slug' => 'pro']);
    Plan::factory()->create(['slug' => 'max']);
    ReferralProgram::query()->create(['name' => 'Launch', 'is_active' => true]);
    $add = ['action' => 'add', 'target' => 'Launch'];

    $this->artisan('referrals:rule', [...$add, '--set' => ['name=Join', 'trigger=verified', 'recipient=referrer', 'reward=credits']])->expectsOutputToContain('credits')->assertFailed();
    $this->artisan('referrals:rule', [...$add, '--set' => ['name=Join', 'trigger=verified', 'recipient=referrer', 'reward=credits', 'credits=400', 'sort_order=0']])->assertSuccessful();
    $this->artisan('referrals:rule', [...$add, '--set' => ['name=Pays', 'trigger=first_payment', 'recipient=referrer', 'reward=credits', 'credits=900', 'sort_order=1', 'conditions.plan_slugs=pro,max']])->assertSuccessful();
    $join = ReferralRule::query()->where('name', 'Join')->sole();
    $pays = ReferralRule::query()->where('name', 'Pays')->sole();
    expect($pays->getAttribute('conditions'))->toBe(['plan_slugs' => ['pro', 'max']]);

    $this->artisan('referrals:rule', ['action' => 'update', 'target' => $join->id, '--set' => ['credits=250']])->assertSuccessful();
    $this->artisan('referrals:rule', ['action' => 'toggle', 'target' => $join->id])->expectsOutputToContain('now off')->assertSuccessful();
    $this->artisan('referrals:rule', ['action' => 'move', 'target' => $pays->id, '--position' => '0'])->assertSuccessful();
    expect($join->refresh()->credits)->toBe(250)->and($join->getAttribute('is_active'))->toBeFalse()
        ->and(ReferralRule::query()->orderBy('sort_order')->pluck('name')->all())->toBe(['Pays', 'Join']);

    $this->artisan('referrals:rule', ['action' => 'delete', 'target' => $join->id])->expectsConfirmation('Delete "Join"? Rewards it already gave are kept.', 'no')->assertSuccessful();
    expect(ReferralRule::query()->count())->toBe(2);
    $this->artisan('referrals:rule', ['action' => 'delete', 'target' => $join->id, '--force' => true])->assertSuccessful();
    expect(ReferralRule::query()->sole()->id)->toBe($pays->id);
});

it('rejects and restores a referral, and approves and revokes its reward', function (): void {
    $referral = referralAwaitingApproval();
    $reward = ReferralReward::query()->sole();

    $this->artisan('referrals:reward', ['action' => 'list', '--status' => 'awaiting_approval'])->expectsOutputToContain('400 credits')->assertSuccessful();
    $this->artisan('referrals:reward', ['action' => 'approve', 'target' => substr($reward->id, -8)])->assertSuccessful();
    expect($reward->refresh()->status->value)->toBe('granted');
    $this->artisan('referrals:reward', ['action' => 'approve', 'target' => $reward->id])->expectsOutputToContain('already given')->assertFailed();
    $this->artisan('referrals:reward', ['action' => 'revoke', 'target' => $reward->id])->assertSuccessful();
    expect($reward->refresh()->status->value)->toBe('revoked');

    $this->artisan('referrals:referral', ['action' => 'reject', 'referral' => $referral->id])->expectsOutputToContain('--reason')->assertFailed();
    $this->artisan('referrals:referral', ['action' => 'reject', 'referral' => $referral->id, '--reason' => 'Same person'])->assertSuccessful();
    $this->artisan('referrals:referral', ['action' => 'list', '--status' => 'rejected', '--referrer' => $referral->referrer->email])->expectsOutputToContain('Same person')->assertSuccessful();
    $this->artisan('referrals:referral', ['action' => 'show', 'referral' => $referral->id])->expectsOutputToContain('new@person-studio.test')->assertSuccessful();
    $this->artisan('referrals:referral', ['action' => 'restore', 'referral' => $referral->id])->assertSuccessful();
    expect($referral->refresh()->status->value)->toBe('verified');
    $this->artisan('referrals:program', ['action' => 'delete', 'program' => 'Launch', '--force' => true])->expectsOutputToContain('Switch it off instead')->assertFailed();
});

it('gives a reward by hand, only into a workspace the person belongs to', function (): void {
    $member = Workspace::factory()->create()->owner;
    $pro = Plan::factory()->create(['slug' => 'pro', 'tier' => 3]);
    $give = ['action' => 'give', 'target' => $member->email];

    $this->artisan('referrals:reward', $give)->expectsOutputToContain('Pass one of')->assertFailed();
    $this->artisan('referrals:reward', [...$give, '--plan' => 'pro'])->expectsOutputToContain('duration_days')->assertFailed();
    $this->artisan('referrals:reward', [...$give, '--credits' => '100', '--workspace' => Workspace::factory()->create()->id])->expectsOutputToContain('not a member')->assertFailed();
    expect(ReferralReward::query()->count())->toBe(0);

    $this->artisan('referrals:reward', [...$give, '--credits' => '100', '--reason' => 'Thanks'])->assertSuccessful();
    $this->artisan('referrals:reward', [...$give, '--plan' => 'pro', '--days' => '30'])->assertSuccessful();
    expect(ReferralReward::query()->where('reward', 'credits')->sole())->credits->toBe(100)->reason->toBe('Thanks')
        ->and(ReferralReward::query()->where('reward', 'plan_time')->sole()->plan_id)->toBe($pro->id)
        ->and(SuperAdminAuditLog::query()->where('action', 'referrals.reward.given')->count())->toBe(2);
});

it('changes a code by its owner\'s email, and names its programme', function (): void {
    $member = Workspace::factory()->create()->owner->refresh();
    $program = ReferralProgram::query()->create(['name' => 'Partners', 'is_active' => true]);

    $this->artisan('referrals:code', ['code' => $member->email, '--set' => ['code=ravi-2026', 'program=Partners', 'rule_multiplier=1.5', 'max_uses=50']])->assertSuccessful();
    $code = resolve(ReferralCodes::class)->for($member)->refresh();
    expect($code->code)->toBe('RAVI-2026')->and($code->program_id)->toBe($program->id)->and($code->max_uses)->toBe(50)->and($code->rule_multiplier)->toBe('1.50');

    $this->artisan('referrals:code', ['code' => 'ravi-2026', '--set' => ['program=null']])->assertSuccessful();
    expect($code->refresh()->program_id)->toBeNull();
    $this->artisan('referrals:code', ['code' => 'NOBODY'])->assertFailed();
});

it('blocks domains, tries a programme and shows the stats', function (): void {
    $this->artisan('referrals:domain', ['action' => 'add', 'domain' => 'Someone@Farm.test', '--reason' => 'Fake'])->assertSuccessful();
    $this->artisan('referrals:domain', ['action' => 'add', 'domain' => 'farm.test'])->assertFailed();
    $this->artisan('referrals:domain', ['action' => 'list'])->expectsOutputToContain('farm.test')->assertSuccessful();
    $this->artisan('referrals:domain', ['action' => 'remove', 'domain' => 'farm.test'])->assertSuccessful();
    expect(ReferralBlockedDomain::query()->count())->toBe(0);

    $program = ReferralProgram::query()->create(['name' => 'Launch', 'is_active' => true]);
    $program->rules()->create(['name' => 'Ten', 'trigger' => 'milestone', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 400, 'milestone' => 10]);
    $this->artisan('referrals:simulate', ['program' => 'Launch', 'trigger' => 'milestone', '--paying' => '3'])->expectsOutputToContain('Needs 10 paying people.')->assertSuccessful();
    $this->artisan('referrals:simulate', ['program' => 'Launch', 'trigger' => 'manual'])->assertFailed();
    $program->rules()->create(['name' => 'Yearly', 'trigger' => 'first_payment', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 900, 'conditions' => ['billing_intervals' => ['yearly']]]);
    $this->artisan('referrals:simulate', ['program' => 'Launch', 'trigger' => 'first_payment', '--payment-cents' => '9900'])->expectsOutputToContain('does not meet its conditions')->assertSuccessful();
    $this->artisan('referrals:stats', ['--days' => '7'])->expectsOutputToContain('Referrals over the last 7 days')->assertSuccessful();
    expect(ReferralReward::query()->count())->toBe(0);
});
