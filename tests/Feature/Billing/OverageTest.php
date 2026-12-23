<?php

declare(strict_types=1);

use App\Actions\Billing\BillOverage;
use App\Actions\Billing\DeductCredits;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Auth\User;
use App\Models\Billing\OverageInvoice;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\CreditsRunningLow;
use App\Notifications\Billing\OutOfCredits;
use App\Notifications\Billing\OverageCapReached;
use App\Services\Billing\Credits\CreditGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttpClient;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
    $this->stripe = fakePayments([
        'POST /v1/invoiceitems' => ['id' => 'ii_1', 'object' => 'invoiceitem'],
        'POST /v1/invoices' => ['id' => 'in_1', 'object' => 'invoice'],
        'POST /v1/invoices/in_1/finalize' => ['id' => 'in_1', 'object' => 'invoice', 'status' => 'open'],
        'POST /v1/invoices/in_1/pay' => ['id' => 'in_1', 'object' => 'invoice', 'status' => 'paid'],
        'GET /v1/subscriptions/sub_overage' => ['id' => 'sub_overage', 'object' => 'subscription', 'default_payment_method' => 'pm_saved'],
    ]);

    $this->workspace = Workspace::factory()->create();
    Subscription::factory()->for($this->workspace)->create(['gateway_id' => 'sub_overage', 'plan_id' => Plan::query()->where('slug', 'starter')->value('id'), 'current_period_starts_at' => now()->startOfMonth(), 'current_period_ends_at' => now()->startOfMonth()->addMonth()]);
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_123']);
    Passport::actingAs($this->workspace->owner);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/** Charge the workspace for a made-up piece of work. */
function spend(Workspace $workspace, int $credits): void
{
    resolve(DeductCredits::class)->handle($workspace, $credits, User::factory()->create());
}

it('keeps running past zero into overage, up to the limit, once turned on', function (): void {
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/billing/overage", ['enabled' => true, 'limit' => 500])
        ->assertOk()
        ->assertJsonPath('data.overage.effective_limit', 500);

    spend($this->workspace, 4500 + 300);

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/overage")
        ->assertJsonPath('data.overage.credits_used', 300)
        ->assertJsonPath('data.overage.credits_remaining', 200);
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/credits")
        ->assertJsonPath('data.0.overage_credits', 300);

    resolve(CreditGate::class)->assertCanSpend($this->workspace->fresh() ?? $this->workspace, 200);
    expect(fn () => resolve(CreditGate::class)->assertCanSpend($this->workspace->fresh() ?? $this->workspace, 201))
        ->toThrow(InsufficientCredits::class);
});

it('charges what overage can not cover as debt', function (): void {
    $this->workspace->forceFill(['credit_overage_enabled' => true, 'credit_overage_limit' => 100])->save();

    spend($this->workspace, 4500 + 150);

    expect($this->workspace->fresh()?->credit_debt)->toBe(50);
});

it('names the overage limit, once, when that is what ran out', function (): void {
    $this->workspace->forceFill(['credit_overage_enabled' => true, 'credit_overage_limit' => 100])->save();

    spend($this->workspace, 4500 + 100);
    spend($this->workspace->fresh() ?? $this->workspace, 10);

    Notification::assertSentToTimes($this->workspace->owner, OverageCapReached::class, 1);
    Notification::assertNotSentTo($this->workspace->owner, OutOfCredits::class);
});

it('refuses overage on a plan without it', function (): void {
    Subscription::query()->delete();

    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/billing/overage", ['enabled' => true])
        ->assertForbidden()
        ->assertJsonPath('errors.feature', 'credit_overage');
});

it('bills overage once its period has ended, and only once', function (): void {
    $this->workspace->forceFill(['credit_overage_enabled' => true])->save();
    spend($this->workspace, 4500 + 1000);

    $this->travel(1)->month();
    $this->artisan('billing:bill-overage')->assertSuccessful();
    $this->artisan('billing:bill-overage')->assertSuccessful();

    $invoice = OverageInvoice::query()->sole();

    expect($invoice->status)->toBe('paid')
        ->and($invoice->amount_cents)->toBe(650)
        ->and(collect($this->stripe->requests)->first(fn (array $request): bool => str_ends_with($request['url'], '/pay'))['params']['payment_method'] ?? null)->toBe('pm_saved')
        ->and(UsagePeriod::query()->where('overage_credits_used', '>', 0)->sole()->overage_credits_billed)->toBe(1000);
});

it('puts unpaid overage back for the next run when the charge fails', function (): void {
    ApiRequestor::setHttpClient(new FakeStripeHttpClient);
    $this->workspace->forceFill(['credit_overage_enabled' => true])->save();
    spend($this->workspace, 4500 + 1000);
    $this->travel(1)->month();

    expect(fn () => resolve(BillOverage::class)->handle($this->workspace))->toThrow(RuntimeException::class);

    expect(OverageInvoice::query()->sole()->status)->toBe('failed')
        ->and(UsagePeriod::query()->where('overage_credits_used', '>', 0)->sole()->overage_credits_billed)->toBe(0);
});

it('emails owners at each usage threshold once and when credits run out', function (): void {
    spend($this->workspace, 3400);
    spend($this->workspace, 10);

    Notification::assertSentToTimes($this->workspace->owner, CreditsRunningLow::class, 1);

    spend($this->workspace, 1100);

    Notification::assertSentToTimes($this->workspace->owner, CreditsRunningLow::class, 2);
    Notification::assertSentTo($this->workspace->owner, OutOfCredits::class, fn (OutOfCredits $sent): bool => is_array($sent->data['upgrade'] ?? null) && $sent->data['upgrade']['credits_monthly'] > 4500);
});

it('saves custom thresholds sorted', function (): void {
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/billing/credit-notifications", ['thresholds' => [90, 50], 'out_of_credits_enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.credit_notifications.thresholds', [50, 90])
        ->assertJsonPath('data.credit_notifications.out_of_credits_enabled', false);
});

it('counts overage against the period as it stands after the workspace lock', function (): void {
    $this->workspace->forceFill(['credit_overage_enabled' => true, 'credit_overage_limit' => 100])->save();
    spend($this->workspace, 4500);

    $bumped = false;
    UsagePeriod::retrieved(function (UsagePeriod $period) use (&$bumped): void {
        if (! $bumped) {
            $bumped = true;
            DB::table('usage_periods')->where('id', $period->id)->update(['overage_credits_used' => 80]);
        }
    });

    spend($this->workspace, 80);

    $period = UsagePeriod::query()->where('workspace_id', $this->workspace->id)->sole();

    expect($period->overage_credits_used)->toBe(100)
        ->and($this->workspace->fresh()?->credit_debt)->toBe(60);
});
