<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_get_me', category: 'zoho_desk')]
class ZohoDeskGetMeNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected agent and checks the connection works.';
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
        $me = $this->desk($context, $config, 'GET', '/myinfo');

        return ['id' => isset($me['id']) ? Cast::string($me['id']) : null, 'name' => trim(Cast::string($me['firstName'] ?? '').' '.Cast::string($me['lastName'] ?? '')) ?: null, 'email' => $me['emailId'] ?? null, 'role' => $me['roleName'] ?? null];
    }
}
