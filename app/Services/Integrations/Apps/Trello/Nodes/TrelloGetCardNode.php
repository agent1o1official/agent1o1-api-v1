<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_get_card', category: 'trello')]
class TrelloGetCardNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Get Card';
    }

    public function description(): string
    {
        return 'Reads a card with its labels, checklists and attachment count.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $card = $this->trello($context, $config, 'GET', '/cards/'.$this->id($config, 'card_id', 'The card'), ['checklists' => 'all', 'attachments' => 'true', 'attachment_fields' => 'name,url']);

        return [
            ...$this->shapeCard(Cast::array($card)),
            'attachments' => array_values(array_map(fn (array $file): array => ['name' => $file['name'] ?? null, 'url' => $file['url'] ?? null], array_filter((array) ($card['attachments'] ?? []), is_array(...)))),
            'checklists' => array_values(array_map(fn (array $list): array => ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null, 'items' => array_values(array_map(fn (array $item): array => ['id' => $item['id'] ?? null, 'name' => $item['name'] ?? null, 'done' => ($item['state'] ?? '') === 'complete'], array_filter((array) ($list['checkItems'] ?? []), is_array(...))))], array_filter((array) ($card['checklists'] ?? []), is_array(...)))),
        ];
    }
}
