<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_archive_all_cards', category: 'trello')]
class TrelloArchiveAllCardsNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Archive All Cards in List';
    }

    public function description(): string
    {
        return 'Archives every card in a list. Archived cards can be restored from the board menu.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
                'list_id' => $this->listField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'list_id', 'The list');

        $this->trello($context, $config, 'POST', "/lists/{$id}/archiveAllCards");

        return ['archived' => true, 'list_id' => $id];
    }
}
