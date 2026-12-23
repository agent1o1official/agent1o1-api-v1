<?php

declare(strict_types=1);

use App\Actions\Workspaces\TransferOwnership;
use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\ReferralActivation;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Workspaces\Role;
use App\Events\Billing\SubscriptionPaidAgain;
use App\Exceptions\Billing\ReferralRefused;
use App\Jobs\Billing\MoveBillingEmailJob;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditPack;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\FreeCreditClaim;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralVisit;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PlanEnding;
use App\Notifications\Billing\ReferralJoined;
use App\Notifications\Billing\ReferralMilestoneReached;
use App\Notifications\Billing\ReferralRewardGranted;
use App\Services\Billing\Abuse\IdentitySignals;
use App\Services\Billing\Referrals\ReferralCodes;
use App\Services\Billing\Referrals\ReferralPersonalData;
use App\Services\Billing\Referrals\ReferralRewards;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    Plan::factory()->free()->create();
    $this->home = Workspace::factory()->create();
    $this->home->owner->update(['email' => 'ravi@shah-studio.test']);
    $this->referrer = $this->home->owner->refresh();
    $this->program = ReferralProgram::query()->create(['name' => 'Give and get', 'is_active' => true, 'hold_days' => 14])->refresh();
    $this->code = resolve(ReferralCodes::class)->for($this->referrer)->refresh();
});

/** Make a new person who used the referrer's link. */
function joinWith(string $code, array $attributes = []): Referral
{
    $joined = User::factory()->create(['email' => Str::random(8).'@'.Str::random(8).'.test', ...$attributes])->refresh();

    return resolve(Referrals::class)->claim($joined, $code);
}

/** Give a referred person a workspace they pay for. */
function payFor(Referral $referral, array $attributes = []): Subscription
{
    $workspace = Workspace::factory()->create(['owner_id' => $referral->referred_id]);

    return Subscription::factory()->create(['workspace_id' => $workspace->id, ...$attributes]);
}

/** Add a rule to the programme. */
function rewardRule(ReferralProgram $program, array $attributes): void
{
    $program->rules()->create(['name' => 'Reward', 'trigger' => 'first_payment', 'recipient' => 'referrer', 'reward' => 'credits', 'credits' => 500, ...$attributes]);
}

it('greets a visitor, joins them to the link, and shows the referrer only a first name', function (): void {
    rewardRule($this->program, ['trigger' => 'verified', 'recipient' => 'referred', 'credits' => 200]);

    $this->postJson('/api/v1/referrals/visits', ['code' => strtolower($this->code->code)])->assertOk()->assertJsonPath('data.valid', true)->assertJsonPath('data.rewards.0.credits', 200);
    $this->postJson('/api/v1/referrals/visits', ['code' => 'NOTACODE'])->assertOk()->assertJsonPath('data.valid', false);

    $joined = User::factory()->create(['name' => 'Asha Patel', 'email' => 'asha@patel-studio.test']);
    Passport::actingAs($joined->refresh());
    $this->postJson('/api/v1/referrals/claim', ['code' => $this->code->code])->assertCreated();
    $this->postJson('/api/v1/referrals/claim', ['code' => $this->code->code])->assertUnprocessable();
    Notification::assertSentTo($this->referrer, ReferralJoined::class);

    Passport::actingAs($this->referrer);
    $response = $this->getJson('/api/v1/referrals')->assertOk()
        ->assertJsonPath('data.totals.visits', 1)
        ->assertJsonPath('data.totals.joined', 1)
        ->assertJsonPath('data.referrals.0.name', 'Asha');
    expect($response->getContent())->not->toContain('Patel')->not->toContain($joined->email);
});

it('keeps where a visit came from, and joins a new account to its link at signup with that campaign', function (): void {
    createPasswordClient();
    $this->postJson('/api/v1/referrals/visits', ['code' => $this->code->code, 'visitor_id' => 'v-1', 'landing_url' => 'https://example.test/pricing', 'referrer_url' => 'https://news.test/post', 'utm_source' => 'newsletter', 'utm_campaign' => 'spring'])->assertOk();
    $visit = ReferralVisit::query()->sole();
    expect($visit->ip_hash)->toHaveLength(64)->and($visit->ip_hash)->not->toBe('127.0.0.1');

    $this->postJson('/api/v1/auth/register', ['name' => 'Asha Patel', 'email' => 'asha@patel-studio.test', 'password' => 'Str0ng-pass!', 'password_confirmation' => 'Str0ng-pass!', 'referral_code' => strtolower($this->code->code), 'referral_visitor_id' => 'v-1'])->assertCreated();
    $referral = Referral::query()->sole();
    expect($referral->referrer_id)->toBe($this->referrer->id)
        ->and($referral->source)->toBe(['utm_source' => 'newsletter', 'utm_campaign' => 'spring', 'landing_url' => 'https://example.test/pricing', 'referrer_url' => 'https://news.test/post'])
        ->and($visit->refresh()->claimed_by)->toBe($referral->referred_id);

    $this->postJson('/api/v1/auth/register', ['name' => 'Bo', 'email' => 'bo@other-studio.test', 'password' => 'Str0ng-pass!', 'password_confirmation' => 'Str0ng-pass!', 'referral_code' => 'NOTACODE'])->assertCreated();
    expect(Referral::query()->count())->toBe(1);
});

it('pays once, only after the hold, when the new person starts paying', function (): void {
    rewardRule($this->program, []);
    $referral = joinWith($this->code->code);
    expect($referral->status)->toBe(ReferralStatus::Verified);

    payFor($referral);
    $this->artisan('referrals:advance')->assertSuccessful();
    $this->artisan('referrals:advance')->assertSuccessful();

    expect($referral->refresh()->status)->toBe(ReferralStatus::Converted)
        ->and(ReferralReward::query()->sole()->status)->toBe(ReferralRewardStatus::Held)
        ->and(CreditGrant::query()->where('source', CreditGrantSource::Referral)->exists())->toBeFalse();

    $this->travel(15)->days();
    $this->artisan('referrals:advance')->assertSuccessful();
    $this->artisan('referrals:advance')->assertSuccessful();

    $grant = CreditGrant::query()->where('source', CreditGrantSource::Referral)->sole();
    expect($grant->workspace_id)->toBe($this->home->id)->and($grant->amount)->toBe(500);
    Notification::assertSentToTimes($this->referrer, ReferralRewardGranted::class, 1);
});

it('does not count an unverified account, a trial, or work in a team they only joined', function (): void {
    rewardRule($this->program, ['trigger' => 'activated']);
    $unverified = joinWith($this->code->code, ['email_verified_at' => null]);
    payFor($unverified);
    $trial = joinWith($this->code->code);
    payFor($trial, ['status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addWeek()]);
    $team = Workspace::factory()->withMember($trial->referred, Role::Editor)->create();
    CreditTransaction::query()->create(['workspace_id' => $team->id, 'source_type' => 'workspace', 'source_id' => $team->id, 'credits' => 5, 'reason' => 'work']);

    resolve(Referrals::class)->advanceAll();

    expect($unverified->refresh()->status)->toBe(ReferralStatus::Pending)
        ->and($trial->refresh()->status)->toBe(ReferralStatus::Verified)
        ->and(ReferralReward::query()->exists())->toBeFalse();
});

/** Charge work of one kind to a workspace the referred person owns. */
function chargeWork(Referral $referral, string $source, int $times = 1): void
{
    $workspace = Workspace::query()->where('owner_id', $referral->referred_id)->first() ?? Workspace::factory()->create(['owner_id' => $referral->referred_id]);

    foreach (range(1, $times) as $piece) {
        CreditTransaction::query()->create(['workspace_id' => $workspace->id, 'source_type' => $source, 'source_id' => (string) Str::uuid(), 'credits' => 1, 'reason' => 'work']);
    }
}

it('activates a referral only once the work its program counts is done, enough times and in time', function (): void {
    $this->program->update(['activation_work' => ReferralActivation::Chats, 'activation_min_count' => 3, 'activation_window_days' => 7]);
    $playbooks = joinWith($this->code->code);
    chargeWork($playbooks, 'node_run', 5);
    $tooFew = joinWith($this->code->code);
    chargeWork($tooFew, 'runtime_turn', 2);
    $late = joinWith($this->code->code);
    $this->travel(8)->days(fn () => chargeWork($late, 'runtime_turn', 3));
    $enough = joinWith($this->code->code);
    chargeWork($enough, 'runtime_turn', 3);

    resolve(Referrals::class)->advanceAll();

    expect($enough->refresh()->status)->toBe(ReferralStatus::Activated)
        ->and([$playbooks->refresh()->status, $tooFew->refresh()->status, $late->refresh()->status])->each->toBe(ReferralStatus::Verified);
});

it('lets super admins set what activates a referral, and refuses a rule it does not know', function (): void {
    $headers = superAdminHeaders(superAdmin(SuperAdminRole::Owner));

    $this->patchJson("/api/super-admin/v1/referrals/programs/{$this->program->id}", ['activation_work' => 'playbooks', 'activation_min_count' => 2, 'activation_window_days' => 30], $headers)->assertOk();
    $this->patchJson("/api/super-admin/v1/referrals/programs/{$this->program->id}", ['activation_work' => 'logins'], $headers)->assertJsonValidationErrors('activation_work');

    expect($this->program->refresh())->activation_work->toBe(ReferralActivation::Playbooks)->activation_min_count->toBe(2)->activation_window_days->toBe(30);
});

it('never rewards a subscription that was refunded and canceled', function (): void {
    rewardRule($this->program, []);
    $referral = joinWith($this->code->code);
    $subscription = payFor($referral);
    BillingCustomer::query()->create(['workspace_id' => $subscription->workspace_id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_referred']);
    resolve(Referrals::class)->advanceAll();

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_refund', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_sub', 'customer' => 'cus_referred']]])->assertOk();
    $subscription->update(['status' => SubscriptionStatus::Canceled]);
    $this->travel(15)->days();
    resolve(Referrals::class)->advanceAll();

    expect(ReferralReward::query()->sole()->status)->toBe(ReferralRewardStatus::Revoked)
        ->and(CreditGrant::query()->where('source', CreditGrantSource::Referral)->exists())->toBeFalse();
});

it('takes a given reward back when the payment is refunded later, but not when a subscription just ends', function (): void {
    rewardRule($this->program, []);
    $this->program->update(['hold_days' => 0]);
    $referral = joinWith($this->code->code);
    $subscription = payFor($referral);
    resolve(Referrals::class)->advanceAll();
    $reward = ReferralReward::query()->sole();
    expect($reward->status)->toBe(ReferralRewardStatus::Granted);

    $subscription->update(['status' => SubscriptionStatus::Canceled]);
    resolve(Referrals::class)->advanceAll();
    expect($reward->refresh()->status)->toBe(ReferralRewardStatus::Granted);

    $referral->forceFill(['refunded_at' => now()])->save();
    resolve(Referrals::class)->advanceAll();
    expect($reward->refresh()->status)->toBe(ReferralRewardStatus::Revoked)
        ->and(CreditGrant::query()->findOrFail($reward->credit_grant_id)->remaining)->toBe(0);
});

/** Hand a referred person's workspace to someone else, an hour from now, and get it. */
function handOver(Workspace $workspace, User $to): Workspace
{
    test()->travel(1)->hours();
    $workspace->members()->create(['user_id' => $to->id, 'role' => Role::Editor, 'joined_at' => now()]);
    Bus::fake([MoveBillingEmailJob::class]);

    return resolve(TransferOwnership::class)->handle($workspace, $workspace->owner, $to->id);
}

it('takes a refunded payment back from who owned the workspace when it was paid, not from who owns it now', function (string $paid, string $first, string $second): void {
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, []);
    [$giver, $receiver] = [joinWith($this->code->code), joinWith($this->code->code)];
    $workspace = payFor($giver)->workspace;
    payFor($receiver);
    BillingCustomer::query()->create(['workspace_id' => $workspace->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_shared']);
    resolve(Referrals::class)->advanceAll();
    $before = now()->getTimestamp();
    handOver($workspace, $receiver->referred);
    $this->travel(1)->hours();

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_refund', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_sub', 'customer' => 'cus_shared', 'created' => $paid === 'before' ? $before : now()->getTimestamp()]]])->assertOk();

    expect($giver->rewards()->sole()->status->value)->toBe($first)
        ->and($receiver->rewards()->sole()->status->value)->toBe($second);
})->with([
    'paid before the transfer' => ['before', 'revoked', 'granted'],
    'paid after the transfer' => ['after', 'granted', 'revoked'],
]);

it('takes back the reward for a pack refunded after its workspace changed hands, and leaves the new owner\'s alone', function (): void {
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, []);
    [$giver, $receiver] = [joinWith($this->code->code), joinWith($this->code->code)];
    $workspace = Workspace::factory()->create(['owner_id' => $giver->referred_id]);
    $pack = ['pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd', 'status' => CreditPackStatus::Active, 'purchased_at' => now()];
    $bought = CreditPack::query()->create(['workspace_id' => $workspace->id, ...$pack]);
    CreditPack::query()->create(['workspace_id' => Workspace::factory()->create(['owner_id' => $receiver->referred_id])->id, ...$pack]);
    resolve(Referrals::class)->advanceAll();
    handOver($workspace, $receiver->referred);

    $bought->update(['status' => CreditPackStatus::Refunded]);
    resolve(Referrals::class)->advanceAll();

    expect($giver->rewards()->sole()->status)->toBe(ReferralRewardStatus::Revoked)
        ->and($receiver->rewards()->sole()->status)->toBe(ReferralRewardStatus::Granted);
});

it('does not count what a previous owner paid as a payment by the new owner, until they pay for a period themselves', function (): void {
    rewardRule($this->program, []);
    [$giver, $receiver] = [joinWith($this->code->code), joinWith($this->code->code)];
    $subscription = payFor($giver, ['current_period_starts_at' => now()]);
    handOver($subscription->workspace, $receiver->referred);
    resolve(Referrals::class)->advanceAll();

    expect($giver->refresh()->status)->toBe(ReferralStatus::Converted)
        ->and($receiver->refresh()->status)->toBe(ReferralStatus::Verified);

    $this->travel(1)->months();
    $subscription->update(['current_period_starts_at' => now()]);
    resolve(Referrals::class)->advanceAll();

    expect($receiver->refresh()->status)->toBe(ReferralStatus::Converted);
});

it('records a link that does not count as rejected, without telling the person who joined', function (array $referrer, array $joined): void {
    $this->referrer->update($referrer);
    $person = User::factory()->create($joined)->refresh();
    Passport::actingAs($person);

    $this->postJson('/api/v1/referrals/claim', ['code' => $this->code->code])->assertCreated()->assertJsonMissing(['rejected']);

    expect(Referral::query()->sole()->status)->toBe(ReferralStatus::Rejected);
    Notification::assertNothingSentTo($this->referrer);
})->with([
    'the same inbox with a tag' => [['email' => 'ravi.shah@gmail.com'], ['email' => 'ravishah+two@gmail.com']],
    'the same company' => [['email' => 'a@acme-corp.test'], ['email' => 'b@acme-corp.test']],
]);

it('lets a programme switch off the throwaway-email check, and alerts once when one link signs people up too fast', function (): void {
    config()->set('billing.abuse.disposable_domains', ['mailinator.com']);
    config(['super_admin_alerts.recipients.discord' => 'https://discord.test/hook']);
    Http::fake(['discord.test/*' => Http::response()]);

    expect(joinWith($this->code->code, ['email' => 'one@mailinator.com'])->status)->toBe(ReferralStatus::Rejected);

    $this->program->update(['block_disposable_email' => false, 'velocity_alert_per_hour' => 2]);
    expect(joinWith($this->code->code, ['email' => 'two@mailinator.com'])->status)->not->toBe(ReferralStatus::Rejected);
    joinWith($this->code->code);

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->body(), 'sign-ups in the last hour'));
});

it('refuses old accounts, and everyone while no programme runs', function (): void {
    $old = User::factory()->create()->refresh();
    $this->travel(2)->days();
    Passport::actingAs($old);
    $this->postJson('/api/v1/referrals/claim', ['code' => $this->code->code])->assertUnprocessable();

    $this->program->update(['is_active' => false]);
    Passport::actingAs(User::factory()->create()->refresh());
    $this->postJson('/api/v1/referrals/claim', ['code' => $this->code->code])->assertUnprocessable();
    expect(Referral::query()->exists())->toBeFalse();
});

it('keeps a referrer within the monthly cap and gives a milestone once', function (): void {
    rewardRule($this->program, ['credits' => 300]);
    rewardRule($this->program, ['trigger' => 'milestone', 'milestone' => 2, 'credits' => 50]);
    $this->program->update(['monthly_credit_cap' => 800]);

    foreach (range(1, 3) as $person) {
        payFor(joinWith($this->code->code));
        resolve(Referrals::class)->advanceAll();
    }

    expect(ReferralReward::query()->where('trigger', 'milestone')->count())->toBe(1)
        ->and((int) ReferralReward::query()->sum('credits'))->toBe(800);
    Notification::assertSentToTimes($this->referrer, ReferralMilestoneReached::class, 1);
});

it('adds plan time, stacks it, and gives credits instead to someone already on a better plan', function (): void {
    $pro = Plan::factory()->create(['tier' => 3]);
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30, 'credits' => 75]);

    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();
    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();

    $grant = PlanGrant::query()->sole();
    expect((int) round(now()->diffInDays($grant->expires_at)))->toBe(60)
        ->and($this->home->fresh()?->currentPlan()?->id)->toBe($pro->id);
    Passport::actingAs($this->referrer);
    $this->getJson('/api/v1/referrals')
        ->assertJsonPath('data.totals.plan_days_earned', 60)
        ->assertJsonPath('data.free_plan_time', ['plan' => $pro->name, 'expires_at' => $grant->expires_at?->toJSON()]);

    $grant->update(['expires_at' => now()->subDay()]);
    Subscription::factory()->create(['workspace_id' => $this->home->id, 'plan_id' => Plan::factory()->create(['tier' => 4])->id]);
    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();

    expect(PlanGrant::query()->count())->toBe(1)
        ->and(CreditGrant::query()->where('source', CreditGrantSource::Referral)->sole()->amount)->toBe(75);
});

it('reminds once before earned plan time ends, and again after more time extends it', function (): void {
    $pro = Plan::factory()->create(['tier' => 3]);
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 2]);

    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();
    $this->artisan('billing:remind-ending')->assertSuccessful();
    $this->artisan('billing:remind-ending')->assertSuccessful();

    Notification::assertSentToTimes($this->referrer, PlanEnding::class, 1);

    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();

    expect(PlanGrant::query()->sole()->end_reminded_at)->toBeNull();

    $this->travel(2)->days();
    $this->artisan('billing:remind-ending')->assertSuccessful();
    $this->artisan('billing:remind-ending')->assertSuccessful();

    Notification::assertSentToTimes($this->referrer, PlanEnding::class, 2);
});

it('follows a rule\'s own dates, hold, plan conditions and share of the plan price', function (): void {
    $team = Plan::factory()->create(['slug' => 'team', 'price_monthly' => 5000]);
    rewardRule($this->program, ['name' => 'Ended', 'ends_at' => now()->subDay()]);
    rewardRule($this->program, ['name' => 'Other plans', 'conditions' => ['plan_slugs' => ['enterprise']]]);
    rewardRule($this->program, ['name' => 'Share', 'reward' => 'invoice_credit', 'credits' => null, 'amount_percent' => 20, 'hold_days' => 3, 'conditions' => ['plan_slugs' => ['team']]]);

    $referral = joinWith($this->code->code);
    payFor($referral, ['plan_id' => $team->id]);
    resolve(Referrals::class)->advanceAll();

    $reward = ReferralReward::query()->sole();
    expect($reward->amount_cents)->toBe(1000)->and((int) round(now()->diffInDays($reward->grant_after)))->toBe(3);
});

it('rewards only payments that meet a rule\'s smallest amount, billing interval and place in line', function (): void {
    rewardRule($this->program, ['name' => 'Yearly', 'conditions' => ['billing_intervals' => ['yearly'], 'min_payment_cents' => 50000]]);
    rewardRule($this->program, ['name' => 'Second to third', 'trigger' => 'repeat_payment', 'conditions' => ['nth_payment_min' => 2, 'nth_payment_max' => 3]]);
    $plan = Plan::factory()->create(['price_monthly' => 9900, 'price_yearly' => 99000]);
    $earned = fn (string $rule): int => ReferralReward::query()->whereIn('rule_id', $this->program->rules()->where('name', $rule)->select('id'))->count();

    $monthly = joinWith($this->code->code);
    $subscription = payFor($monthly, ['plan_id' => $plan->id, 'interval' => 'monthly', 'current_period_starts_at' => now()]);
    resolve(Referrals::class)->advanceAll();
    expect($monthly->refresh()->status)->toBe(ReferralStatus::Converted)->and($earned('Yearly'))->toBe(0);

    payFor(joinWith($this->code->code), ['plan_id' => $plan->id, 'interval' => 'yearly']);
    resolve(Referrals::class)->advanceAll();
    expect($earned('Yearly'))->toBe(1);

    foreach (range(1, 3) as $month) {
        $subscription->update(['current_period_starts_at' => now()->addMonths($month)]);
        event(new SubscriptionPaidAgain($subscription));
        event(new SubscriptionPaidAgain($subscription));
    }

    expect($monthly->refresh()->payment_count)->toBe(4)->and($earned('Second to third'))->toBe(2);
});

it('gives fallback credits, adds the time anyway, or skips a plan reward for someone already on as good a plan, as the rule says', function (string $onPlan, int $planGrants, int $credits, string $status): void {
    $pro = Plan::factory()->create(['tier' => 3]);
    Subscription::factory()->create(['workspace_id' => $this->home->id, 'plan_id' => Plan::factory()->create(['tier' => 4])->id]);
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30, 'credits' => null, 'fallback_credits' => 90, 'if_already_on_plan' => $onPlan]);

    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();

    expect(PlanGrant::query()->count())->toBe($planGrants)
        ->and((int) CreditGrant::query()->where('source', CreditGrantSource::Referral)->sum('amount'))->toBe($credits)
        ->and(ReferralReward::query()->sole()->status->value)->toBe($status);
})->with([
    'credits' => ['credits', 0, 90, 'granted'],
    'extend' => ['extend', 1, 0, 'granted'],
    'skip' => ['skip', 0, 0, 'revoked'],
]);

it('gives what plan time is worth in credits when no fallback is set, within the month\'s limit', function (): void {
    $pro = Plan::factory()->create(['tier' => 3, 'credits_monthly' => 600]);
    Subscription::factory()->create(['workspace_id' => $this->home->id, 'plan_id' => $pro->id]);
    $this->program->update(['hold_days' => 0, 'monthly_credit_cap' => 1000]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30, 'credits' => null]);

    foreach (range(1, 3) as $join) {
        joinWith($this->code->code);
        resolve(Referrals::class)->advanceAll();
    }

    expect(CreditGrant::query()->where('source', CreditGrantSource::Referral)->oldest()->oldest('id')->pluck('amount')->all())->toBe([600, 400])
        ->and(ReferralReward::query()->where('status', ReferralRewardStatus::Held)->count())->toBe(1);

    $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addHour());
    resolve(Referrals::class)->advanceAll();
    expect(ReferralReward::query()->where('status', ReferralRewardStatus::Held)->count())->toBe(0)
        ->and((int) CreditGrant::query()->where('source', CreditGrantSource::Referral)->sum('amount'))->toBe(1600);
});

it('takes the price of plan time off the next invoice for a payer through Stripe, and gives credits to others', function (): void {
    fakePayments(['POST /v1/customers/cus_ravi/balance_transactions' => ['id' => 'cbtxn_1', 'object' => 'customer_balance_transaction']]);
    $pro = Plan::factory()->create(['tier' => 3, 'price_monthly' => 9900, 'credits_monthly' => 600]);
    $subscription = Subscription::factory()->create(['workspace_id' => $this->home->id, 'plan_id' => $pro->id]);
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30, 'credits' => null, 'if_already_on_plan' => 'invoice_credit']);

    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();
    expect(ReferralReward::query()->sole())->balance_transaction_id->toBeNull()->credits->toBe(600);

    BillingCustomer::query()->create(['workspace_id' => $this->home->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_ravi']);
    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();
    $reward = ReferralReward::query()->whereNotNull('balance_transaction_id')->sole();
    expect($reward->status)->toBe(ReferralRewardStatus::Granted)->and($reward->amount_cents)->toBe(9900)->and($reward->credits)->toBeNull()->and($reward->plan_grant_id)->toBeNull();
    Notification::assertSentTo($this->referrer, ReferralRewardGranted::class, fn (ReferralRewardGranted $sent): bool => str_contains($sent->body ?? '', 'comes off your next invoice'));

    Passport::actingAs($this->referrer);
    $this->getJson('/api/v1/referrals')
        ->assertJsonPath('data.totals.invoice_credit_cents', 9900)
        ->assertJsonPath('data.free_plan_time', null);

    $subscription->update(['gateway' => PaymentGateway::Razorpay]);
    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();
    ApiRequestor::setHttpClient(null);
    expect(ReferralReward::query()->whereNotNull('balance_transaction_id')->count())->toBe(1)
        ->and(ReferralReward::query()->whereNotNull('credit_grant_id')->count())->toBe(2);
});

it('shows a member with a brand new link zero visits', function (): void {
    Passport::actingAs(User::factory()->create());

    $this->getJson('/api/v1/referrals')->assertOk()->assertJsonPath('data.totals.visits', 0);
});

it('lets a member choose free words and only a workspace they own', function (): void {
    $taken = resolve(ReferralCodes::class)->for(User::factory()->create());
    Passport::actingAs($this->referrer);

    $this->patchJson('/api/v1/referrals', ['code' => 'ravi-teams'])->assertOk()->assertJsonPath('data.code', 'RAVI-TEAMS');
    $this->patchJson('/api/v1/referrals', ['code' => $taken->code])->assertUnprocessable();
    $this->patchJson('/api/v1/referrals', ['reward_workspace_id' => Workspace::factory()->create()->id])->assertUnprocessable();
    $this->patchJson('/api/v1/referrals', ['reward_workspace_id' => $this->home->id])->assertOk()->assertJsonPath('data.reward_workspace_id', $this->home->id)
        ->assertJsonPath('data.enabled', true)->assertJsonPath('data.can_customize_code', false);
    $this->patchJson('/api/v1/referrals', ['code' => 'ravi-again'])->assertUnprocessable();

    $this->code->refresh()->update(['custom_code_set_at' => null]);
    $this->getJson('/api/v1/referrals')->assertJsonPath('data.can_customize_code', true);
    $this->program->update(['allow_custom_codes' => false]);
    $this->patchJson('/api/v1/referrals', ['code' => 'ravi-again'])->assertUnprocessable();
    $this->getJson('/api/v1/referrals')->assertJsonPath('data.can_customize_code', false);
});

it('honours a partner code\'s own programme, reward multiplier, use limit and end date', function (): void {
    $partner = ReferralProgram::query()->create(['name' => 'Partners', 'is_active' => true, 'hold_days' => 0])->refresh();
    rewardRule($partner, ['credits' => 100]);
    rewardRule($partner, ['recipient' => 'referred', 'credits' => 100]);
    $this->code->update(['program_id' => $partner->id, 'rule_multiplier' => 2.5, 'max_uses' => 1]);

    $referral = joinWith($this->code->code);
    payFor($referral);
    $this->artisan('referrals:advance')->assertSuccessful();

    expect($referral->program_id)->toBe($partner->id)
        ->and(ReferralReward::query()->where('user_id', $this->referrer->id)->sole()->credits)->toBe(250)
        ->and(ReferralReward::query()->where('user_id', $referral->referred_id)->sole()->credits)->toBe(100)
        ->and(fn (): Referral => joinWith($this->code->code))->toThrow(ReferralRefused::class);

    $this->code->update(['max_uses' => null, 'expires_at' => now()->subMinute()]);
    expect(fn (): Referral => joinWith($this->code->code))->toThrow(ReferralRefused::class);

    $this->code->update(['expires_at' => null]);
    $partner->update(['is_active' => false]);
    expect(joinWith($this->code->code)->program_id)->toBe($this->program->id);
});

it('pages through the people who joined', function (): void {
    foreach (range(1, 3) as $ignored) {
        joinWith($this->code->code);
    }

    Passport::actingAs($this->referrer);
    $this->getJson('/api/v1/referrals?per_page=2')->assertOk()->assertJsonCount(2, 'data.referrals')->assertJsonPath('data.pages.referrals_total', 3)->assertJsonPath('data.pages.has_more', true);
    $this->getJson('/api/v1/referrals?per_page=2&page=2')->assertJsonCount(1, 'data.referrals')->assertJsonPath('data.pages.has_more', false);
    $this->getJson('/api/v1/referrals?per_page=500')->assertUnprocessable();
});

it('rewards each later payment once, with money off the next Stripe invoice that can be taken back', function (): void {
    $stripe = fakePayments(['POST /v1/customers/cus_ravi/balance_transactions' => ['id' => 'cbtxn_1', 'object' => 'customer_balance_transaction']]);
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'repeat_payment', 'recipient' => 'referrer', 'reward' => 'invoice_credit', 'credits' => null, 'amount_cents' => 900]);
    $referral = joinWith($this->code->code);
    $subscription = payFor($referral, ['plan_id' => Plan::factory()->create()->id, 'status' => SubscriptionStatus::Active, 'current_period_starts_at' => now()]);
    resolve(Referrals::class)->advanceAll();
    expect($referral->refresh()->status)->toBe(ReferralStatus::Converted);

    event(new SubscriptionPaidAgain($subscription));
    event(new SubscriptionPaidAgain($subscription));
    resolve(Referrals::class)->advanceAll();
    expect(ReferralReward::query()->sole()->status)->toBe(ReferralRewardStatus::Held);

    BillingCustomer::query()->create(['workspace_id' => $this->home->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_ravi']);
    resolve(Referrals::class)->advanceAll();
    $reward = ReferralReward::query()->sole();
    expect($reward->status)->toBe(ReferralRewardStatus::Granted)->and($reward->balance_transaction_id)->toBe('cbtxn_1');

    resolve(ReferralRewards::class)->revoke($reward, 'Mistake');
    $subscription->update(['current_period_starts_at' => now()->addMonth()]);
    event(new SubscriptionPaidAgain($subscription));

    expect(array_map(fn (array $call): int => (int) $call['params']['amount'], array_values(array_filter($stripe->requests, fn (array $call): bool => str_contains($call['path'] ?? $call['url'] ?? '', 'balance_transactions')))))->toBe([-900, 900])
        ->and(ReferralReward::query()->count())->toBe(2);
    ApiRequestor::setHttpClient(null);
});

it('makes the free trial longer by the days earned', function (): void {
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'verified', 'recipient' => 'referred', 'reward' => 'trial_days', 'credits' => null, 'days' => 10]);
    $referral = joinWith($this->code->code);
    $workspace = Workspace::factory()->create(['owner_id' => $referral->referred_id]);
    resolve(Referrals::class)->advanceAll();

    expect(resolve(ReferralRewards::class)->trialDays($workspace))->toBe(10)
        ->and(resolve(ReferralRewards::class)->trialDays($this->home))->toBe(0);
});

it('never counts sign-ups from a blocked domain, or one under it', function (): void {
    ReferralBlockedDomain::query()->create(['domain' => 'farm.test']);

    expect(joinWith($this->code->code, ['email' => 'a@mail.farm.test'])->status)->toBe(ReferralStatus::Rejected)
        ->and(joinWith($this->code->code, ['email' => 'a@notfarm.test'])->status)->toBe(ReferralStatus::Verified);
});

it('takes back the reward for a subscription payment the customer disputed, finding who paid and when from the charge', function (): void {
    fakePayments(['GET /v1/charges/ch_1' => ['id' => 'ch_1', 'object' => 'charge', 'customer' => 'cus_referred', 'created' => now()->getTimestamp()]]);
    config()->set('payments.gateways.stripe.webhook.secret', 'whsec_test');
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, []);
    $referral = joinWith($this->code->code);
    $subscription = payFor($referral);
    BillingCustomer::query()->create(['workspace_id' => $subscription->workspace_id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_referred']);
    resolve(Referrals::class)->advanceAll();
    expect(ReferralReward::query()->sole()->status)->toBe(ReferralRewardStatus::Granted);
    handOver($subscription->workspace, User::factory()->create());

    $body = (string) json_encode(['id' => 'evt_dispute', 'type' => 'charge.dispute.created', 'data' => ['object' => ['id' => 'dp_1', 'object' => 'dispute', 'charge' => 'ch_1', 'payment_intent' => 'pi_sub']]]);
    $at = time();
    $this->call('POST', '/api/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", 'whsec_test')], $body)->assertOk();
    $subscription->update(['status' => SubscriptionStatus::Canceled]);
    resolve(Referrals::class)->advanceAll();

    expect($referral->refresh()->refunded_at)->not->toBeNull()
        ->and(ReferralReward::query()->sole()->status)->toBe(ReferralRewardStatus::Revoked);
    ApiRequestor::setHttpClient(null);
});

it('counts a sign-up only within the attribution window after the visit', function (): void {
    $this->program->update(['attribution_window_days' => 7]);
    $old = User::factory()->create()->refresh();
    $recent = User::factory()->create()->refresh();

    expect(fn () => resolve(Referrals::class)->claim($old, $this->code->code, [], now()->subDays(8)))->toThrow(ReferralRefused::class, 'too long ago');
    expect(resolve(Referrals::class)->claim($recent, $this->code->code, [], now()->subDays(6))->referrer_id)->toBe($this->referrer->id);
});

it('rewards only referrers on the plans the programme names', function (): void {
    $pro = Plan::factory()->create();
    $this->program->update(['referrer_plan_ids' => [$pro->id]]);

    expect(joinWith($this->code->code)->status)->toBe(ReferralStatus::Rejected);

    Subscription::factory()->create(['workspace_id' => $this->home->id, 'plan_id' => $pro->id]);
    expect(joinWith($this->code->code)->status)->not->toBe(ReferralStatus::Rejected);
});

it('stops a referrer stacking more plan time than the programme allows', function (): void {
    $pro = Plan::factory()->create(['tier' => 3]);
    $this->program->update(['hold_days' => 0, 'max_stacked_plan_days' => 45]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30]);

    foreach (range(1, 3) as $ignored) {
        joinWith($this->code->code);
        resolve(Referrals::class)->advanceAll();
    }

    expect((int) round(now()->diffInDays(PlanGrant::query()->sole()->expires_at)))->toBe(45)
        ->and(ReferralReward::query()->where('status', ReferralRewardStatus::Revoked)->count())->toBe(1);
});

it('lets a programme count people before they confirm their email, and moves a referral on the moment they do', function (): void {
    $unverified = joinWith($this->code->code, ['email_verified_at' => null]);
    expect($unverified->status)->toBe(ReferralStatus::Pending);

    $unverified->referred->markEmailAsVerified();
    event(new Verified($unverified->referred));
    expect($unverified->refresh()->status)->toBe(ReferralStatus::Verified);

    $this->program->update(['require_verified_email' => false]);
    expect(joinWith($this->code->code, ['email_verified_at' => null])->status)->toBe(ReferralStatus::Verified);
});

it('takes a reward back at once on a full refund, and on a partial one only when the programme says so', function (bool $revokeOnPartial, string $expected): void {
    config()->set('payments.gateways.stripe.webhook.secret', 'whsec_test');
    $this->program->update(['hold_days' => 0, 'revoke_on_partial_refund' => $revokeOnPartial]);
    rewardRule($this->program, []);
    $referral = joinWith($this->code->code);
    $subscription = payFor($referral);
    BillingCustomer::query()->create(['workspace_id' => $subscription->workspace_id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_referred']);
    resolve(Referrals::class)->advanceAll();

    $body = (string) json_encode(['id' => 'evt_refund', 'type' => 'charge.refunded', 'data' => ['object' => ['id' => 'ch_1', 'object' => 'charge', 'customer' => 'cus_referred', 'payment_intent' => 'pi_sub', 'refunded' => false, 'amount' => 5000, 'amount_refunded' => 1000]]]);
    $at = time();
    $this->call('POST', '/api/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", 'whsec_test')], $body)->assertOk();

    expect(ReferralReward::query()->sole()->status->value)->toBe($expected);
})->with([
    'partial refunds count' => [true, 'revoked'],
    'partial refunds ignored' => [false, 'granted'],
]);

it('rewards a first payment only when it was made in a way the rule names', function (): void {
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['name' => 'Subscribers', 'credits' => 300, 'conditions' => ['payment_sources' => ['subscription']]]);
    rewardRule($this->program, ['name' => 'Pack buyers', 'credits' => 100, 'conditions' => ['payment_sources' => ['credit_pack', 'lifetime']]]);
    $referral = joinWith($this->code->code);
    payFor($referral);

    resolve(Referrals::class)->advanceAll();

    expect(ReferralReward::query()->sole()->credits)->toBe(300);
});

it('rejects two accounts that refer each other', function (): void {
    $referral = joinWith($this->code->code);
    $back = resolve(ReferralCodes::class)->for($referral->referred);

    $mutual = resolve(Referrals::class)->claim($this->referrer, $back->code);

    expect($mutual->status)->toBe(ReferralStatus::Rejected)
        ->and($mutual->rejection_reason)->toBe('Two accounts can\'t refer each other.');
});

it('does not count an inbox that already had free credits under a deleted account', function (): void {
    $old = User::factory()->create(['email' => 'asha@patel-studio.test']);
    FreeCreditClaim::query()->create(['user_id' => $old->id, 'workspace_id' => Workspace::factory()->create(['owner_id' => $old->id])->id, 'email_hash' => resolve(IdentitySignals::class)->emailHash($old), 'decision' => 'granted']);
    $old->delete();

    expect(joinWith($this->code->code, ['email' => 'asha@patel-studio.test'])->status)->toBe(ReferralStatus::Rejected);
});

it('leaves refunded people out of a milestone', function (): void {
    rewardRule($this->program, ['trigger' => 'milestone', 'milestone' => 2]);
    $first = joinWith($this->code->code);
    payFor($first);
    resolve(Referrals::class)->advanceAll();
    $first->forceFill(['refunded_at' => now()])->save();

    payFor(joinWith($this->code->code));
    resolve(Referrals::class)->advanceAll();

    expect(ReferralReward::query()->exists())->toBeFalse();
});

it('takes back the reward for a refunded pack even when a trial was left unpaid', function (): void {
    rewardRule($this->program, []);
    $referral = joinWith($this->code->code);
    $subscription = payFor($referral, ['status' => SubscriptionStatus::Canceled, 'current_period_starts_at' => now(), 'trial_ends_at' => now()->addWeek()]);
    $pack = CreditPack::query()->create(['workspace_id' => $subscription->workspace_id, 'pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd', 'status' => CreditPackStatus::Active]);
    resolve(Referrals::class)->advanceAll();

    $pack->update(['status' => CreditPackStatus::Refunded]);
    $this->travel(15)->days();
    resolve(Referrals::class)->advanceAll();

    expect(ReferralReward::query()->sole()->status)->toBe(ReferralRewardStatus::Revoked)
        ->and(CreditGrant::query()->where('source', CreditGrantSource::Referral)->exists())->toBeFalse();
});

it('keeps the credits given instead of plan time within the monthly cap', function (): void {
    $pro = Plan::factory()->create(['tier' => 3]);
    Subscription::factory()->create(['workspace_id' => $this->home->id, 'plan_id' => Plan::factory()->create(['tier' => 4])->id]);
    $this->program->update(['hold_days' => 0, 'monthly_credit_cap' => 100]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30, 'credits' => null, 'fallback_credits' => 90]);

    foreach (range(1, 3) as $ignored) {
        joinWith($this->code->code);
    }

    resolve(Referrals::class)->advanceAll();

    expect((int) CreditGrant::query()->where('source', CreditGrantSource::Referral)->sum('amount'))->toBe(100)
        ->and(ReferralReward::query()->where('status', ReferralRewardStatus::Held)->count())->toBe(1);
});

it('gives several due plan rewards in one pass', function (): void {
    $pro = Plan::factory()->create(['tier' => 3]);
    $this->program->update(['hold_days' => 1]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30]);
    joinWith($this->code->code);
    joinWith($this->code->code);
    $this->travel(2)->days();

    expect(resolve(Referrals::class)->advanceAll())->toBe(2);
});

it('exports the link a person joined through', function (): void {
    $referral = joinWith($this->code->code);

    expect(resolve(ReferralPersonalData::class)->personalData($referral->referred)['referrals']['joined_through_a_link'])->toHaveCount(1);
});

it('sizes the allowance to the plan given as reward time at once', function (): void {
    $pro = Plan::factory()->create(['tier' => 3, 'price_monthly' => 2000, 'credits_monthly' => 9000]);
    $this->program->update(['hold_days' => 0]);
    rewardRule($this->program, ['trigger' => 'verified', 'reward' => 'plan_time', 'plan_id' => $pro->id, 'days' => 30]);

    joinWith($this->code->code);
    resolve(Referrals::class)->advanceAll();

    expect(UsagePeriod::query()->where('workspace_id', $this->home->id)->latest('starts_at')->first()?->credits_limit)->toBe(9000);
});
