<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'hubspot_remove_contacts_from_list', category: 'hubspot')]
class HubSpotRemoveFromListNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Remove Contacts from List';
    }

    public function description(): string
    {
        return 'Takes contacts off a static list. They stay in HubSpot.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'contact_ids'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => Field::text('List id', 'The number in the list\'s address. Only static lists can be changed.'),
                'contact_ids' => Field::list('Contacts', 'One contact id per row.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->numericId($config, 'list_id', 'The list');
        $ids = $config['contact_ids'] ?? [];
        $ids = array_values(array_unique(array_map(fn (mixed $id): string => $this->numericId(['id' => $id], 'id', 'A contact'), array_filter(is_array($ids) ? $ids : (preg_split('/[\\s,]+/', Cast::string($ids)) ?: []), fn (mixed $id): bool => trim(Cast::string($id)) !== ''))));

        if ($ids === [] || count($ids) > 100000) {
            throw new InvalidArgumentException('Give at least one contact id.');
        }

        foreach (array_chunk($ids, 100) as $chunk) {
            $this->hubspot($context, $config, 'PUT', "/crm/v3/lists/{$list}/memberships/remove", [], $chunk);
        }

        return ['removed' => count($ids), 'list_id' => $list];
    }
}
