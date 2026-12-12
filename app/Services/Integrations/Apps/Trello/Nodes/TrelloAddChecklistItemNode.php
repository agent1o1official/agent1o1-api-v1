<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_add_checklist_item', category: 'trello')]
class TrelloAddChecklistItemNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Add Checklist Item';
    }

    public function description(): string
    {
        return 'Adds an item to a checklist.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['checklist_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'checklist_id' => Field::text('Checklist id', 'From Add Checklist to Card or Get Card.'),
                'name' => Field::text('Item'),
                'checked' => Field::advanced(Field::boolean('Already done', null, false)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'checklist_id', 'The checklist');
        $item = $this->trello($context, $config, 'POST', "/checklists/{$id}/checkItems", [], ['name' => $this->requiredString($config, 'name', 'The item'), 'checked' => (bool) ($config['checked'] ?? false)]);

        return ['id' => $item['id'] ?? null, 'name' => $item['name'] ?? null, 'done' => ($item['state'] ?? '') === 'complete'];
    }
}
