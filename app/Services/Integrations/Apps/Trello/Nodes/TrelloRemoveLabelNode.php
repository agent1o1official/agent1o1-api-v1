<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_remove_label', category: 'trello')]
class TrelloRemoveLabelNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Remove Label from Card';
    }

    public function description(): string
    {
        return 'Takes a label off a card.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id', 'label_id'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
                'board_id' => $this->boardField(),
                'label_id' => Field::dynamic('Label', 'trello.labels', null, 'Urgent', dependsOn: ['board_id']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'card_id', 'The card');
        $label = $this->id($config, 'label_id', 'The label');

        $this->trello($context, $config, 'DELETE', "/cards/{$id}/idLabels/{$label}");

        return ['removed' => true, 'card_id' => $id, 'label_id' => $label];
    }
}
