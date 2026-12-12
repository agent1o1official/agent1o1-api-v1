<?php

declare(strict_types=1);
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Plan;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\ClientRepository;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttpClient;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Create the first-party password client the auth endpoints sign in through. */
function createPasswordClient(): void
{
    $client = resolve(ClientRepository::class)->createPasswordGrantClient('Agent1o1', 'users', confidential: true);

    config()->set('passport.password_client_id', $client->getKey());
    config()->set('passport.password_client_secret', $client->plainSecret);
}

/**
 * Turn Stripe and Razorpay on with test keys, clear every gateway price, and answer Stripe from canned JSON.
 *
 * Any call a test hasn't set up fails, so no test reaches a real gateway.
 *
 * @param  array<string, array<string, mixed>>  $stripeResponses  Keyed by "METHOD path".
 */
function fakePayments(array $stripeResponses = []): FakeStripeHttpClient
{
    Plan::query()->update(collect(BillingInterval::cases())
        ->flatMap(fn (BillingInterval $interval): array => array_filter([$interval->gatewayPriceColumn(PaymentGateway::Stripe), $interval->gatewayPriceColumn(PaymentGateway::Razorpay)]))
        ->mapWithKeys(fn (string $column): array => [$column => null])
        ->all());

    config()->set('payments.gateways.stripe.secret', 'sk_test_123');
    config()->set('payments.gateways.razorpay', [...config()->array('payments.gateways.razorpay'), 'enabled' => true, 'key_id' => 'rzp_test', 'key_secret' => 'rzp_secret']);

    $stripe = new FakeStripeHttpClient($stripeResponses);
    ApiRequestor::setHttpClient($stripe);
    Http::preventStrayRequests();

    return $stripe;
}
