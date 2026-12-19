<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_list_lists', category: 'brevo')]
class BrevoListListsNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: List Lists';
    }

    public function description(): string
    {
        return 'Lists the account\'s contact lists with their sizes.';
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
        $lists = $this->listAll($context, $config, '/contacts/lists', 'lists', ['sort' => 'desc'], 1000, 50);

        return ['lists' => array_map(fn (array $list): array => ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null, 'folder_id' => $list['folderId'] ?? null, 'subscribers' => $list['uniqueSubscribers'] ?? null, 'blocked' => $list['totalBlacklisted'] ?? null], $lists), 'count' => count($lists)];
    }
}
