<?php

declare(strict_types=1);

use App\Enums\Billing\CancellationOutcome;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\SubscriptionCancellation;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    $this->stripe = fakePayments([
        'GET /v1/coupons/retention-5pct-3mo' => ['id' => 'retention-5pct-3mo', 'object' => 'coupon'],
        'GET /v1/subscriptions/sub_123' => ['id' => 'sub_123', 'object' => 'subscription', 'discounts' => []],
        'POST /v1/subscriptions/sub_123' => ['id' => 'sub_123', 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => true, 'current_period_end' => now()->addWeek()->getTimestamp()],
    ]);
    Plan::query()->where('slug', 'starter')->update(['stripe_price_id_monthly' => 'price_starter']);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_monthly' => 'price_pro']);

    $this->workspace = Workspace::factory()->create();
    Subscription::factory()->for($this->workspace)->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'gateway_id' => 'sub_123']);
    Passport::actingAs($this->workspace->owner);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

it('offers a discount for price, a cheaper plan for low use and help when things are hard', function (): void {
    $reasons = collect($this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancellation")->assertOk()->json('data.reasons'))
        ->pluck('offer', 'value');

    expect($reasons['too_expensive'])->toBe(['type' => 'discount', 'percent_off' => 5, 'months' => 3])
        ->and($reasons['not_using_enough'])->toBe(['type' => 'downgrade', 'percent_off' => null, 'months' => null])
        ->and($reasons['too_hard'])->toBe(['type' => 'help', 'percent_off' => null, 'months' => null])
        ->and($reasons['project_ended'])->toBeNull();
});

it('applies the discount once, then offers a cheaper plan within the cooldown', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancellation/accept-offer", ['offer' => 'discount', 'reason' => 'too_expensive'])
        ->assertOk()
        ->assertJsonPath('data.outcome', 'discount_accepted');

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancellation/accept-offer", ['offer' => 'discount', 'reason' => 'too_expensive'])
        ->assertUnprocessable();

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancellation")
        ->assertJsonPath('data.reasons.0.offer.type', 'downgrade');
});

it('records why someone cancelled and what they were offered', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancel", ['reason' => 'too_expensive', 'comment' => 'Over budget'])
        ->assertOk();

    $record = SubscriptionCancellation::query()->sole();

    expect($record->outcome)->toBe(CancellationOutcome::Canceled)
        ->and($record->reason?->value)->toBe('too_expensive')
        ->and($record->offer?->value)->toBe('discount')
        ->and($record->comment)->toBe('Over budget');
});

it('alerts the operators when a subscriber asks for help instead of cancelling', function (): void {
    config(['super_admin_alerts.recipients.discord' => 'https://discord.test/hook']);
    Http::fake(['discord.test/*' => Http::response()]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancellation/accept-offer", ['offer' => 'help', 'reason' => 'too_hard', 'comment' => 'Setup is confusing'])
        ->assertOk()
        ->assertJsonPath('data.outcome', 'help_requested');

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'asked for help instead of cancelling'));
});
