<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'pipedrive_search_persons', category: 'pipedrive')]
class PipedriveSearchPeopleNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Search People';
    }

    public function description(): string
    {
        return 'Finds persons by words in their name, email or notes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['term'],
            'properties' => [
                ...$this->credentialFields(),
                'term' => Field::text('Search', 'At least 2 characters.', 'acme'),
                'exact' => Field::advanced(Field::boolean('Exact match only', null, false)),
                'limit' => Field::integer('Max results', null, 25, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $term = $this->requiredString($config, 'term', 'The search');

        if (mb_strlen($term) < 2 && ! ($config['exact'] ?? false)) {
            throw new InvalidArgumentException('Search for at least 2 characters.');
        }

        $found = $this->pipedrive($context, $config, 'GET', '/persons/search', ['term' => $term, 'exact_match' => (bool) ($config['exact'] ?? false), 'limit' => $this->limit($config, 25, 500)]);
        $items = array_values(array_filter(array_map(fn (mixed $row): ?array => is_array($row) && is_array($row['item'] ?? null) ? $row['item'] : null, Cast::array(data_get($found, 'data.items') ?? []))));

        return ['persons' => array_map($this->shapeRecord(...), Cast::rows($items)), 'count' => count($items)];
    }
}
