<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'trello_create_label', category: 'trello')]
class TrelloCreateLabelNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Create Label';
    }

    public function description(): string
    {
        return 'Adds a label to a board.';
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
                'name' => Field::text('Name', null, 'Urgent'),
                'color' => Field::select('Colour', ['yellow' => 'Yellow', 'purple' => 'Purple', 'blue' => 'Blue', 'red' => 'Red', 'green' => 'Green', 'orange' => 'Orange', 'black' => 'Black', 'sky' => 'Sky', 'pink' => 'Pink', 'lime' => 'Lime'], null, 'red'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $color = Cast::string($config['color'] ?? 'red');

        if (! in_array($color, ['yellow', 'purple', 'blue', 'red', 'green', 'orange', 'black', 'sky', 'pink', 'lime'], true)) {
            throw new InvalidArgumentException("\"{$color}\" is not a Trello label colour.");
        }

        $label = $this->trello($context, $config, 'POST', '/labels', [], ['name' => $this->requiredString($config, 'name', 'The name'), 'color' => $color, 'idBoard' => $this->id($config, 'board_id', 'The board')]);

        return ['id' => $label['id'] ?? null, 'name' => $label['name'] ?? null, 'color' => $label['color'] ?? $color];
    }
}
