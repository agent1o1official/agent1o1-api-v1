<?php

declare(strict_types=1);

use App\Data\Billing\PaymentCard;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\TrialClaim;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Abuse\IdentitySignals;
use App\Services\Billing\Abuse\TrialCreditPolicy;
use App\Services\Billing\Credits\CreditGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/** Get the credits a workspace can spend now. */
function freeCredits(Workspace $workspace): ?int
{
    return resolve(CreditGate::class)->available($workspace);
}

it('gives free credits to the owner\'s first workspace only', function (): void {
    $owner = User::factory()->create();
    $first = Workspace::factory()->create(['owner_id' => $owner->id]);
    $this->travel(1)->minute();
    $second = Workspace::factory()->create(['owner_id' => $owner->id]);

    expect(freeCredits($first))->toBe(100)->and(freeCredits($second))->toBe(0);

    Passport::actingAs($owner);
    $this->getJson("/api/v1/workspaces/{$second->id}/billing")
        ->assertJsonPath('data.free_credits.eligible', false)
        ->assertJsonPath('data.free_credits.reason', 'Free credits are included with your first workspace only. Choose a plan or buy credits for this one.');
});

it('waits for a verified email, then gives the free credits', function (): void {
    $owner = User::factory()->unverified()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);

    expect(freeCredits($workspace))->toBe(0);

    $this->get(URL::temporarySignedRoute('internal.auth.verify-email', now()->addHour(), ['id' => $owner->id, 'hash' => hash('sha256', $owner->email)]));

    expect(freeCredits($workspace))->toBe(100);
});

it('refuses free credits to disposable emails and to repeat accounts', function (string $firstEmail, string $secondEmail): void {
    expect(freeCredits(Workspace::factory()->create(['owner_id' => User::factory()->create(['email' => $firstEmail])->id])))->toBe(100);
    $repeat = Workspace::factory()->create(['owner_id' => User::factory()->create(['email' => $secondEmail])->id]);

    expect(freeCredits($repeat))->toBe(0);
})->with([
    'gmail dots and tags' => ['ada.lovelace@gmail.com', 'adalovelace+new@googlemail.com'],
    'disposable' => ['someone@example.com', 'someone-else@mailinator.com'],
]);

it('only records what it would deny in shadow mode', function (): void {
    config()->set('billing.abuse.enforcement', 'shadow');
    $repeat = Workspace::factory()->create(['owner_id' => User::factory()->create(['email' => 'ada@mailinator.com'])->id]);

    expect(freeCredits($repeat))->toBe(100);
});

it('gives one trial per person', function (): void {
    $stripe = fakePayments([
        'POST /v1/customers' => ['id' => 'cus_1', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_1'],
    ]);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_monthly' => 'price_pro']);
    $owner = User::factory()->create();
    $first = Workspace::factory()->create(['owner_id' => $owner->id]);
    $second = Workspace::factory()->create(['owner_id' => $owner->id]);
    $first->subscriptions()->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'gateway' => 'stripe', 'gateway_id' => 'sub_old', 'status' => 'canceled', 'trial_ends_at' => now()->subMonth()]);
    TrialClaim::query()->create(['user_id' => $owner->id, 'workspace_id' => $first->id, 'decision' => 'granted']);
    Passport::actingAs($owner);

    $this->postJson("/api/v1/workspaces/{$second->id}/billing/subscription/checkout", ['plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'interval' => 'monthly'])->assertOk();

    expect(data_get(collect($stripe->requests)->firstWhere('url', 'https://api.stripe.com/v1/checkout/sessions'), 'params.subscription_data.trial_period_days'))->toBeNull();
});

it('ends a trial at once when it starts on a prepaid card', function (): void {
    $stripe = fakePayments([
        'GET /v1/payment_methods/pm_1' => ['id' => 'pm_1', 'object' => 'payment_method', 'card' => ['fingerprint' => 'fp_1', 'funding' => 'prepaid']],
        'POST /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active'],
    ]);
    $workspace = Workspace::factory()->create();

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'customer.subscription.created', 'data' => ['object' => [
        'id' => 'sub_1', 'customer' => 'cus_1', 'status' => 'trialing', 'default_payment_method' => 'pm_1',
        'trial_end' => now()->addDays(14)->getTimestamp(), 'metadata' => ['workspace_id' => $workspace->id],
    ]]])->assertOk();

    expect(collect($stripe->requests)->firstWhere('url', 'https://api.stripe.com/v1/subscriptions/sub_1')['params'] ?? null)->toBe(['trial_end' => 'now']);
});

it('remembers free credits and trials after the account is deleted', function (): void {
    $owner = User::factory()->create(['email' => 'ada@studio.test']);
    $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);
    expect(freeCredits($workspace))->toBe(100);
    TrialClaim::query()->create(['user_id' => $owner->id, 'workspace_id' => $workspace->id, 'email_hash' => resolve(IdentitySignals::class)->emailHash($owner), 'decision' => 'granted']);

    $workspace->delete();
    $owner->delete();
    $again = User::factory()->create(['email' => 'ada@studio.test']);
    $new = Workspace::factory()->create(['owner_id' => $again->id]);

    expect(freeCredits($new))->toBe(0)
        ->and(resolve(TrialCreditPolicy::class)->trialDeniedReason($new, $again))->toBe('You have already used a free trial.');
});

it('refuses a second trial that was checked out before the first one started', function (): void {
    $owner = User::factory()->create();
    [$first, $second] = Workspace::factory()->count(2)->create(['owner_id' => $owner->id]);
    $policy = resolve(TrialCreditPolicy::class);

    expect($policy->checkCard($first, Subscription::factory()->create(['workspace_id' => $first->id]), new PaymentCard('fp_1', 'credit')))->toBeNull()
        ->and($policy->checkCard($second, Subscription::factory()->create(['workspace_id' => $second->id]), new PaymentCard('fp_2', 'credit')))->toBe('You have already used a free trial.');
});
