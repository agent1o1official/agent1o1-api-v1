<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_books_update_contact', category: 'zoho_books')]
class ZohoBooksUpdateContactNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Update Contact';
    }

    public function description(): string
    {
        return 'Changes a customer or vendor. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['contact_id'],
            'properties' => [
                ...$this->credentialFields(),
                'contact_id' => Field::text('Contact id', 'An id from a previous step (a long number).'),
                'name' => Field::text('Name'),
                'company' => Field::text('Company'),
                'notes' => Field::advanced(Field::textarea('Notes')),
                'custom_fields' => Field::advanced(Field::json('Custom fields (JSON)', 'A list of label/value pairs, e.g. [{"customfield_id": "460000000012345", "value": "Gold"}].')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'contact_id', 'The contact');
        $body = array_filter([
            'contact_name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'company_name' => filled($config['company'] ?? null) ? trim(Cast::string($config['company'])) : null,
            'notes' => filled($config['notes'] ?? null) ? Cast::string($config['notes']) : null,
            'custom_fields' => $this->customFieldList($config) ?: null,
        ], fn (mixed $value): bool => $value !== null);

        if ($body === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeContact(Cast::array($this->books($context, $config, 'PUT', "/contacts/{$id}", [], $body)['contact'] ?? []));
    }
}
