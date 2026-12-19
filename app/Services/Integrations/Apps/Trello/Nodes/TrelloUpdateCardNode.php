<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'trello_update_card', category: 'trello')]
class TrelloUpdateCardNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Update Card';
    }

    public function description(): string
    {
        return 'Changes a card\'s title, description, due date or whether it is done or archived. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
                'name' => Field::text('Title'),
                'description' => Field::textarea('Description', 'Empty leaves it as it is.'),
                'due' => Field::advanced(Field::datetime('Due')),
                'due_complete' => Field::advanced(Field::select('Due date', ['unchanged' => 'Leave as it is', 'done' => 'Mark done', 'open' => 'Mark not done'], null, 'unchanged')),
                'archived' => Field::advanced(Field::select('Archive', ['unchanged' => 'Leave as it is', 'yes' => 'Archive', 'no' => 'Restore'], null, 'unchanged')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'card_id', 'The card');
        $done = Cast::string($config['due_complete'] ?? 'unchanged');
        $archived = Cast::string($config['archived'] ?? 'unchanged');
        $changes = [
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'desc' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'due' => $this->date($config, 'due'),
            'dueComplete' => in_array($done, ['done', 'open'], true) ? $done === 'done' : null,
            'closed' => in_array($archived, ['yes', 'no'], true) ? $archived === 'yes' : null,
        ];

        if (array_filter($changes, fn (mixed $value): bool => $value !== null) === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeCard(Cast::array($this->trello($context, $config, 'PUT', "/cards/{$id}", [], $changes)));
    }
}
