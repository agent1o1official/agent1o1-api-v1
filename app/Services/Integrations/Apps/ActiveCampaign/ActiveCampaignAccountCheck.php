<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Apps\ActiveCampaign\Nodes\AbstractActiveCampaignNode;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/** Check an ActiveCampaign key against the account's own API address. */
final class ActiveCampaignAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['activecampaign'];
    }

    /** Check the key, naming the account by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $url = Cast::string($credential->data['api_url'] ?? '');

        try {
            $root = AbstractActiveCampaignNode::apiRoot($url);
        } catch (InvalidArgumentException $exception) {
            return new AccountCheck(false, $exception->getMessage());
        }

        $response = Http::acceptJson()->timeout(10)->withoutRedirecting()->withHeaders(['Api-Token' => $token])->get("{$root}/users/me");

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('user.email') ?? rtrim($url, '/'));
    }
}
