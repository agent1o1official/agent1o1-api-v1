<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_list_members', category: 'trello')]
class TrelloListMembersNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: List Board Members';
    }

    public function description(): string
    {
        return 'Lists the people on a board.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['board_id'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $members = $this->trello($context, $config, 'GET', '/boards/'.$this->id($config, 'board_id', 'The board').'/members', ['fields' => 'id,fullName,username']);

        return ['members' => array_map(fn (array $member): array => ['id' => $member['id'] ?? null, 'name' => $member['fullName'] ?? null, 'username' => $member['username'] ?? null], array_values(array_filter($members, is_array(...)))), 'count' => count($members)];
    }
}
