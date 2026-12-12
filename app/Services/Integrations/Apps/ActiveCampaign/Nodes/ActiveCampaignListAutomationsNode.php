<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_automations', category: 'activecampaign')]
class ActiveCampaignListAutomationsNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Automations';
    }

    public function description(): string
    {
        return 'Lists the account\'s automations.';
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
                'status' => Field::select('Status', ['any' => 'Any', 'active' => 'Active', 'inactive' => 'Inactive'], null, 'any'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = Cast::string($config['status'] ?? 'any');
        $automations = $this->listAll($context, $config, '/automations', 'automations', [], 1000);

        if ($status !== 'any' && $status !== '') {
            $automations = array_values(array_filter($automations, fn (array $automation): bool => Cast::string($automation['status'] ?? '') === ($status === 'active' ? '1' : '2')));
        }

        return ['automations' => array_map(fn (array $automation): array => ['id' => Cast::int($automation['id']), 'name' => $automation['name'] ?? null, 'active' => Cast::string($automation['status'] ?? '') === '1', 'entered' => isset($automation['entered']) ? Cast::int($automation['entered']) : null, 'exited' => isset($automation['exited']) ? Cast::int($automation['exited']) : null, 'created_at' => $this->iso($automation['cdate'] ?? null)], $automations), 'count' => count($automations)];
    }
}
