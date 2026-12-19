<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_mail_get_account', category: 'zoho_mail')]
class ZohoMailGetAccountNode extends AbstractZohoMailNode
{
    public function name(): string
    {
        return 'Zoho Mail: Get Account';
    }

    public function description(): string
    {
        return 'Reads the connected mail account and checks the connection works.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->accountId($context, $config);
        $accounts = (array) ($this->mail($context, $config, 'GET', 'accounts')['data'] ?? []);
        $mine = collect($accounts)->first(fn (mixed $account): bool => is_array($account) && Cast::string($account['accountId'] ?? '') === $id) ?? [];

        return ['id' => $id, 'email' => data_get($mine, 'primaryEmailAddress'), 'name' => data_get($mine, 'displayName'), 'account_count' => count($accounts)];
    }
}
