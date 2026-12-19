<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_get_me', category: 'pipedrive')]
class PipedriveGetMeNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected Pipedrive user and company. Checks the connection works.';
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
        $me = (array) ($this->pipedrive($context, $config, 'GET', '/users/me')['data'] ?? []);

        return ['id' => $me['id'] ?? null, 'name' => $me['name'] ?? null, 'email' => $me['email'] ?? null, 'company' => $me['company_name'] ?? null, 'currency' => $me['default_currency'] ?? null, 'admin' => (bool) ($me['is_admin'] ?? false)];
    }
}
