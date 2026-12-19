<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_delete_card', category: 'trello')]
class TrelloDeleteCardNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Delete Card';
    }

    public function description(): string
    {
        return 'Deletes a card for good. Archiving keeps it; this does not.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'card_id', 'The card');

        $this->trello($context, $config, 'DELETE', "/cards/{$id}");

        return ['deleted' => true, 'card_id' => $id];
    }
}
