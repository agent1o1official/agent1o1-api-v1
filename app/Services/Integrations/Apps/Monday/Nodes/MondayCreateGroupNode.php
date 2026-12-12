<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_create_group', category: 'monday')]
class MondayCreateGroupNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Create Group';
    }

    public function description(): string
    {
        return 'Adds a group (a section of items) to a board.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['board_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
                'name' => Field::text('Name', null, 'This week'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $group = (array) ($this->monday($context, $config, 'mutation ($board: ID!, $name: String!) { create_group(board_id: $board, group_name: $name) { id title } }', ['board' => $this->numericId($config, 'board_id', 'The board'), 'name' => $this->requiredString($config, 'name', 'The name')])['create_group'] ?? []);

        return ['id' => $group['id'] ?? null, 'title' => $group['title'] ?? null];
    }
}
