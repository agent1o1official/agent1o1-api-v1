<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PricingGateways;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('billing.default_plan', 'free');
    $this->admin = superAdmin(SuperAdminRole::Finance);
    $this->headers = superAdminHeaders($this->admin);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

it('keeps the default plan from being renamed, taken off sale, archived or deleted', function (): void {
    $free = Plan::factory()->free()->create(['is_active' => true]);
    $url = "/api/super-admin/v1/pricing/plans/{$free->id}";
    $reason = ['reason' => 'Cleaning up old plans'];

    $this->patchJson($url, ['slug' => 'starter-free'], $this->headers)->assertStatus(409);
    $this->postJson("{$url}/deactivate", $reason, $this->headers)->assertStatus(409);
    $this->postJson("{$url}/archive", $reason, $this->headers)->assertStatus(409);
    $this->deleteJson($url, $reason, $this->headers)->assertStatus(409);

    expect(Plan::default()?->id)->toBe($free->id);

    $this->patchJson($url, ['name' => 'Free forever', 'slug' => 'free'], $this->headers)->assertOk();
});

it('refuses limits and features a plan cannot read', function (): void {
    $plan = Plan::factory()->create(['limits' => ['agents' => 5]]);
    $url = "/api/super-admin/v1/pricing/plans/{$plan->id}";

    $this->patchJson($url, ['limits' => ['agents' => 'unlimited']], $this->headers)->assertUnprocessable();
    $this->patchJson($url, ['features' => ['credit_packs' => 'no']], $this->headers)->assertUnprocessable();

    expect($plan->refresh()->limits)->toBe(['agents' => 5]);
});

it('keeps a replaced Razorpay plan mapped to its plan, and refuses one another plan uses', function (): void {
    $plan = Plan::factory()->create(['razorpay_plan_id_monthly' => 'plan_old']);
    $other = Plan::factory()->create(['razorpay_plan_id_monthly' => 'plan_taken']);
    $url = "/api/super-admin/v1/pricing/plans/{$plan->id}/razorpay";

    $this->putJson($url, stepUp($this->admin, ['razorpay_plan_id_monthly' => 'plan_taken']), $this->headers)->assertUnprocessable();
    $this->putJson($url, stepUp($this->admin, ['razorpay_plan_id_yearly' => 'plan_old']), $this->headers)->assertUnprocessable();
    $this->putJson($url, stepUp($this->admin, ['razorpay_plan_id_monthly' => 'plan_new']), $this->headers)->assertOk();

    expect(Plan::findByGatewayPrice(PaymentGateway::Razorpay, 'plan_old')?->id)->toBe($plan->id)
        ->and($plan->refresh()->intervalForGatewayPrice(PaymentGateway::Razorpay, 'plan_old'))->toBe(BillingInterval::Monthly)
        ->and($other->refresh()->razorpay_plan_id_monthly)->toBe('plan_taken');
});

it('does not reuse an idempotency key when a price goes back to an earlier amount', function (): void {
    $client = new class implements ClientInterface
    {
        /** @var list<string> */
        public array $keys = [];

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            foreach ($headers as $header) {
                if (str_starts_with((string) $header, 'Idempotency-Key:')) {
                    $this->keys[] = (string) $header;
                }
            }

            return ['{"id":"price_x","object":"price"}', 200, []];
        }
    };
    config()->set('payments.gateways.stripe.secret', 'sk_test_123');
    ApiRequestor::setHttpClient($client);
    $gateways = resolve(PricingGateways::class);

    $gateways->stripePrice('prod_1', BillingInterval::Monthly, 2900, 'price_a');
    $gateways->stripePrice('prod_1', BillingInterval::Monthly, 2900, 'price_c');

    expect($client->keys)->toHaveCount(2)
        ->and($client->keys[0])->not->toBe($client->keys[1]);
});
