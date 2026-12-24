<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;

/** Check a Stripe secret or restricted key by reading its account. */
final class StripeAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['stripe'];
    }

    /** Check the key, naming the business and whether it is in test mode. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        if (preg_match('/^(sk|rk)_(live|test)_/', $token) !== 1) {
            return new AccountCheck(false, "A Stripe secret key starts with sk_ (or rk_ for a restricted key). A publishable key (pk_) can't be used.");
        }

        $response = Http::acceptJson()->timeout(10)->withToken($token)->get('https://api.stripe.com/v1/account');
        $name = $response->json('business_profile.name') ?? $response->json('settings.dashboard.display_name') ?? $response->json('email') ?? $response->json('id');

        return AccountCheck::fromResponse($response, $credential->connector->name, Cast::string($name).(str_contains($token, '_test_') ? ' (test mode)' : ''));
    }
}
