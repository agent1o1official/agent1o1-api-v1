<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_list_departments', category: 'zoho_desk')]
class ZohoDeskListDepartmentsNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: List Departments';
    }

    public function description(): string
    {
        return 'Lists the departments, whose ids a new ticket needs.';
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
        $departments = $this->listAll($context, $config, '/departments', [], 100);

        return ['departments' => array_map(fn (array $department): array => ['id' => isset($department['id']) ? Cast::string($department['id']) : null, 'name' => $department['name'] ?? null, 'enabled' => (bool) ($department['isEnabled'] ?? true)], $departments), 'count' => count($departments)];
    }
}
