<?php

declare(strict_types=1);

use App\Actions\Billing\ApplySubscriptionUpdate;
use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Notifications\NotificationDigestItem;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\CreditPackPurchased;
use App\Notifications\Billing\PaymentFailed;
use App\Notifications\Billing\PaymentRecovered;
use App\Notifications\Billing\PlanEnding;
use App\Notifications\Billing\PlanPurchased;
use App\Notifications\Billing\SubscriptionRenewed;
use App\Notifications\Billing\TrialEnding;
use App\Notifications\Integrations\AccountNeedsReconnect;
use App\Notifications\Notifications\DailySummary;
use App\Notifications\Runs\RunFailed;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(PlanSeeder::class);
    Http::preventStrayRequests();
    $this->travelTo(now()->startOfSecond());
    $this->admin = User::factory()->create();
    $this->workspace = Workspace::factory()->withMember($this->admin, Role::Admin)->create();
    $this->owner = $this->workspace->owner;
    $this->pro = Plan::query()->where('slug', 'pro')->sole();
});

/** Give the workspace a subscription to Pro. */
function proSubscription(object $test, array $attributes = []): Subscription
{
    return Subscription::factory()->for($test->workspace)->create(['plan_id' => $test->pro->id, 'gateway_id' => 'sub_1', 'status' => SubscriptionStatus::Active, 'interval' => BillingInterval::Monthly, 'current_period_starts_at' => now()->subMonth(), 'current_period_ends_at' => now(), ...$attributes]);
}

/** Apply the gateway's latest view of that subscription. */
function gatewaySays(object $test, SubscriptionStatus $status, array $attributes = []): void
{
    resolve(ApplySubscriptionUpdate::class)->handle(new SubscriptionUpdate(PaymentGateway::Stripe, [
        'gateway_id' => 'sub_1', 'gateway_customer_id' => null, 'gateway_price' => null, 'status' => $status, 'interval' => BillingInterval::Monthly, 'plan_id' => $test->pro->id,
        'trial_ends_at' => null, 'ends_at' => null, 'current_period_starts_at' => null, 'current_period_ends_at' => null, ...$attributes,
    ], $test->workspace->id));
}

it('tells owners and admins once when a payment fails, and when it recovers', function (): void {
    Notification::fake();
    proSubscription($this);

    gatewaySays($this, SubscriptionStatus::PastDue);
    gatewaySays($this, SubscriptionStatus::PastDue);
    gatewaySays($this, SubscriptionStatus::Unpaid);
    Notification::assertSentToTimes($this->owner, PaymentFailed::class, 1);
    Notification::assertSentToTimes($this->admin, PaymentFailed::class, 1);

    gatewaySays($this, SubscriptionStatus::Active, ['current_period_starts_at' => now()->toImmutable()]);
    Notification::assertSentToTimes($this->owner, PaymentRecovered::class, 1);
    Notification::assertNotSentTo($this->owner, PlanPurchased::class);
    Notification::assertNotSentTo($this->owner, SubscriptionRenewed::class);
});

it('says when a subscription renews, but not for other updates', function (): void {
    Notification::fake();
    proSubscription($this);

    gatewaySays($this, SubscriptionStatus::Active);
    Notification::assertNothingSent();

    gatewaySays($this, SubscriptionStatus::Active, ['current_period_starts_at' => now()->toImmutable()]);
    gatewaySays($this, SubscriptionStatus::Active, ['current_period_starts_at' => now()->toImmutable()]);
    Notification::assertSentToTimes($this->owner, SubscriptionRenewed::class, 1);
});

it('reminds once before a trial, a cancelled subscription or granted time ends', function (): void {
    Notification::fake();
    $subscription = proSubscription($this, ['status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDays(5)]);

    $this->artisan('billing:remind-ending')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travel(3)->days();
    $this->artisan('billing:remind-ending')->assertSuccessful();
    $this->artisan('billing:remind-ending')->assertSuccessful();
    Notification::assertSentToTimes($this->owner, TrialEnding::class, 1);

    $subscription->update(['status' => SubscriptionStatus::Active, 'ends_at' => now()->addDays(2)]);
    $other = Workspace::factory()->create();
    PlanGrant::query()->create(['workspace_id' => $other->id, 'plan_id' => $this->pro->id, 'source' => PlanGrantSource::Manual, 'status' => PlanGrantStatus::Active, 'price_cents' => 0, 'currency' => 'USD', 'granted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->artisan('billing:remind-ending')->assertSuccessful();
    $this->artisan('billing:remind-ending')->assertSuccessful();
    Notification::assertSentToTimes($this->owner, PlanEnding::class, 1);
    Notification::assertSentToTimes($other->owner, PlanEnding::class, 1);

    gatewaySays($this, SubscriptionStatus::Active);
    gatewaySays($this, SubscriptionStatus::Active, ['ends_at' => now()->addDays(2)->toImmutable()]);
    $this->artisan('billing:remind-ending')->assertSuccessful();
    Notification::assertSentToTimes($this->owner, PlanEnding::class, 2);
});

it('reports a failed workflow run to owners, admins and whoever started it, but not its inner runs or step tests', function (): void {
    Notification::fake();
    $starter = User::factory()->create();
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Invoices', 'slug' => 'invoices', 'created_by' => $this->owner->id]);
    $attributes = ['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => $workflow->id, 'workflow_id' => $workflow->id, 'status' => RunStatus::Running, 'triggered_by' => $starter->id];
    $run = Run::query()->create($attributes);

    Run::query()->create([...$attributes, 'parent_run_id' => $run->id])->markFailed('Inner');
    Run::query()->create([...$attributes, 'trigger_type' => 'node_test'])->markFailed('Test');
    Notification::assertNothingSent();

    $run->markFailed('The sheet is gone.');

    foreach ([$this->owner, $this->admin, $starter] as $person) {
        Notification::assertSentTo($person, RunFailed::class, fn (RunFailed $alert): bool => $alert->title === '"Invoices" failed' && $alert->body === 'The sheet is gone.' && $alert->data['run_id'] === $run->id);
    }
});

it('checks connected accounts in the background and alerts once when one stops working', function (): void {
    Notification::fake();
    $connector = Connector::factory()->oauth()->create();
    $credential = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $connector->id, 'created_by' => $this->admin->id, 'name' => 'Mail', 'scope' => 'personal', 'data' => ['access_token' => 'old', 'refresh_token' => 'refresh'], 'expires_at' => now()->subMinute()]);
    Http::fake(['*' => Http::response(['error' => 'invalid_grant'], 400)]);

    $this->artisan('connectors:check')->assertSuccessful();
    $this->travel(2)->days();
    $this->artisan('connectors:check')->assertSuccessful();

    expect($credential->refresh()->last_test_ok)->toBeFalse();
    Notification::assertSentToTimes($this->admin, AccountNeedsReconnect::class, 1);
    Notification::assertNotSentTo($this->owner, AccountNeedsReconnect::class);
});

it('holds emails for a daily summary when asked to', function (): void {
    Passport::actingAs($this->owner);
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/notification-preferences", ['preferences' => [['key' => 'billing.credit_pack_purchased', 'email' => true, 'email_digest' => true]]])
        ->assertOk()->assertJsonPath('data.preferences.0.email_digest', true);
    $this->owner->notify(new CreditPackPurchased($this->workspace, 5000));
    expect(NotificationDigestItem::query()->count())->toBe(1);
    Notification::fake();

    $this->artisan('notifications:send-summaries')->assertSuccessful();
    $this->artisan('notifications:send-summaries')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, DailySummary::class, 1);
    Notification::assertSentTo($this->owner, DailySummary::class, fn (DailySummary $summary): bool => $summary->items[0]['action_url'] !== null && str_contains((string) $summary->toMail()->subject, '1 notification'));
    expect(NotificationDigestItem::query()->count())->toBe(0);
});
