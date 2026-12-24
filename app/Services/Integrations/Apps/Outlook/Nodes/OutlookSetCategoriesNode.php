<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'outlook_set_categories', category: 'outlook')]
class OutlookSetCategoriesNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Set Categories';
    }

    public function description(): string
    {
        return 'Adds categories to a message, removes some, or replaces them all.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'categories'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'categories' => Field::list('Categories', 'One category name per row, e.g. Red category.', 'Blue category'),
                'mode' => Field::select('What to do', ['add' => 'Add to the ones it has', 'remove' => 'Remove from the ones it has', 'replace' => 'Replace them all'], null, 'add'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $path = '/me/messages/'.$this->pathId($config, 'message_id', 'The message');
        $given = $config['categories'] ?? [];
        $given = array_values(array_unique(array_filter(array_map(fn (mixed $category): string => trim(Cast::string($category)), is_array($given) ? $given : explode(',', Cast::string($given))))));
        $mode = Cast::string($config['mode'] ?? 'add');

        if ($given === [] && $mode !== 'replace') {
            throw new InvalidArgumentException('Give at least one category.');
        }

        $current = $mode === 'replace' ? [] : Cast::strings($this->get($context, $path, $config, ['$select' => 'categories'])['categories'] ?? []);
        $categories = match ($mode) {
            'remove' => array_values(array_diff($current, $given)),
            'replace' => $given,
            default => array_values(array_unique([...$current, ...$given])),
        };

        $this->patch($context, $path, $config, ['categories' => $categories]);

        return ['message_id' => trim(Cast::string($config['message_id'])), 'categories' => $categories];
    }
}
