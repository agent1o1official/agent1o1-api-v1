<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_list_agents', category: 'zoho_desk')]
class ZohoDeskListAgentsNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: List Agents';
    }

    public function description(): string
    {
        return 'Lists the support agents, to assign tickets to.';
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
        $agents = $this->listAll($context, $config, '/agents', ['status' => 'ACTIVE'], 200);

        return ['agents' => array_map(fn (array $agent): array => ['id' => isset($agent['id']) ? Cast::string($agent['id']) : null, 'name' => trim(Cast::string($agent['firstName'] ?? '').' '.Cast::string($agent['lastName'] ?? '')) ?: ($agent['name'] ?? null), 'email' => $agent['emailId'] ?? null], $agents), 'count' => count($agents)];
    }
}
