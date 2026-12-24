<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'trello_create_card', category: 'trello')]
class TrelloCreateCardNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Create Card';
    }

    public function description(): string
    {
        return 'Adds a card to a list, with a description, due date, labels and members.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
                'list_id' => $this->listField(),
                'name' => Field::text('Title', null, 'Write the launch email'),
                'description' => Field::textarea('Description'),
                'due' => Field::advanced(Field::datetime('Due')),
                'label_ids' => Field::advanced(Field::dynamic('Labels', 'trello.labels', null, 'Urgent', dependsOn: ['board_id'], multiple: true, type: 'array')),
                'member_ids' => Field::advanced(Field::dynamic('Members', 'trello.members', null, 'Ada', dependsOn: ['board_id'], multiple: true, type: 'array')),
                'url_source' => Field::advanced(Field::text('Attach a link', 'A web address added as an attachment.')),
                'position' => Field::advanced(Field::text('Position', 'top, bottom, or a number. Empty is the bottom.', 'top')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $labels = $this->ids($config['label_ids'] ?? [], 'A label');
        $members = $this->ids($config['member_ids'] ?? [], 'A member');
        $link = trim(Cast::string($config['url_source'] ?? ''));

        if ($link !== '' && ! preg_match('~^https?://~i', $link)) {
            throw new InvalidArgumentException('The link must start with http:// or https://.');
        }

        $card = $this->trello($context, $config, 'POST', '/cards', [], [
            'idList' => $this->id($config, 'list_id', 'The list'),
            'name' => $this->requiredString($config, 'name', 'The title'),
            'desc' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'due' => $this->date($config, 'due'),
            'idLabels' => $labels === [] ? null : implode(',', $labels),
            'idMembers' => $members === [] ? null : implode(',', $members),
            'urlSource' => $link === '' ? null : $link,
            'pos' => $this->position($config),
        ]);

        return $this->shapeCard(Cast::array($card));
    }
}
