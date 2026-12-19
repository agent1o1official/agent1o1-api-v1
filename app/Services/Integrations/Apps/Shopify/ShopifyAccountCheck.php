<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Apps\Shopify\Nodes\AbstractShopifyNode;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;

/** Check a Shopify admin token against its store's myshopify address. */
final class ShopifyAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['shopify'];
    }

    /** Check the token, naming the store. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $shop = AbstractShopifyNode::normalizeShop(Cast::string($credential->data['shop'] ?? ''));

        if ($shop === null) {
            return new AccountCheck(false, "Shopify needs the store address, like your-store.myshopify.com (not the store's own domain).");
        }

        $response = Http::acceptJson()->timeout(10)->withHeaders(['X-Shopify-Access-Token' => $token])->get("https://{$shop}/admin/api/".AbstractShopifyNode::API_VERSION.'/shop.json');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('shop.name') ?? $shop);
    }
}
