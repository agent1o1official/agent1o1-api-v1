<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_list_comments', category: 'trello')]
class TrelloListCommentsNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: List Comments';
    }

    public function description(): string
    {
        return 'Lists the comments on a card, newest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $actions = $this->trello($context, $config, 'GET', '/cards/'.$this->id($config, 'card_id', 'The card').'/actions', ['filter' => 'commentCard', 'limit' => $this->limit($config, 25)]);
        $comments = array_map($this->shapeAction(...), Cast::rows(array_values(array_filter($actions, is_array(...)))));

        return ['comments' => $comments, 'count' => count($comments)];
    }
}
