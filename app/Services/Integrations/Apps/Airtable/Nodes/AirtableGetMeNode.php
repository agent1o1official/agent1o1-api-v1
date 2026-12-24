<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'airtable_get_me', category: 'airtable')]
class AirtableGetMeNode extends AbstractAirtableNode
{
    public function name(): string
    {
        return 'Airtable: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected Airtable user and the scopes of the token. Checks the connection works.';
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
        $me = $this->airtable($context, $config, 'GET', '/meta/whoami');

        return ['id' => $me['id'] ?? null, 'email' => $me['email'] ?? null, 'scopes' => array_values((array) ($me['scopes'] ?? []))];
    }
}
