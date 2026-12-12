<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_move_card', category: 'trello')]
class TrelloMoveCardNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Move Card';
    }

    public function description(): string
    {
        return 'Moves a card to another list, on the same board or another.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id', 'list_id'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
                'board_id' => $this->boardField('To board'),
                'list_id' => $this->listField('To list'),
                'position' => Field::advanced(Field::text('Position', 'top, bottom, or a number. Empty is the bottom.', 'top')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'card_id', 'The card');
        $card = $this->trello($context, $config, 'PUT', "/cards/{$id}", [], [
            'idList' => $this->id($config, 'list_id', 'The list'),
            'idBoard' => filled($config['board_id'] ?? null) ? $this->id($config, 'board_id', 'The board') : null,
            'pos' => $this->position($config),
        ]);

        return $this->shapeCard(Cast::array($card));
    }
}
