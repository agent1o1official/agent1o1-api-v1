<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_create_checklist', category: 'trello')]
class TrelloCreateChecklistNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Add Checklist to Card';
    }

    public function description(): string
    {
        return 'Adds a checklist to a card, with its first items.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
                'name' => Field::text('Name', null, 'Launch steps'),
                'items' => Field::list('Items', 'One item per row.', 'Write the email'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'card_id', 'The card');
        $items = array_values(array_filter(array_map(fn (mixed $item): string => trim(Cast::string($item)), (array) ($config['items'] ?? []))));
        $checklist = $this->trello($context, $config, 'POST', '/checklists', [], ['idCard' => $id, 'name' => $this->requiredString($config, 'name', 'The name')]);

        foreach ($items as $item) {
            $this->trello($context, $config, 'POST', '/checklists/'.$this->id(Cast::array($checklist), 'id', 'The checklist').'/checkItems', [], ['name' => $item]);
        }

        return ['id' => $checklist['id'] ?? null, 'name' => $checklist['name'] ?? null, 'card_id' => $id, 'items_added' => count($items)];
    }
}
