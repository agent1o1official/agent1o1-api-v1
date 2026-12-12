<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_create_person', category: 'pipedrive')]
class PipedriveCreatePersonNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Create Person';
    }

    public function description(): string
    {
        return 'Creates a person.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Ada Lovelace'),
                'emails' => Field::emails('Emails', 'The first is the main one.'),
                'phones' => Field::advanced(Field::list('Phones', 'One number per row; the first is the main one.')),
                'org_id' => Field::advanced(Field::text('Organization id', 'A number, from a previous step.')),
                'owner_id' => $this->userField(),
                'custom_fields' => $this->customFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = [
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'email' => $this->contactList($config, 'emails', true),
            'phone' => $this->contactList($config, 'phones', false),
            'org_id' => $this->optionalId($config, 'org_id', 'The organization'),
            'owner_id' => $this->optionalId($config, 'owner_id', 'The owner'),
            ...$this->customFields($config),
        ];
        $created = (array) ($this->pipedrive($context, $config, 'POST', '/persons', [], $body)['data'] ?? []);

        return $this->shapeRecord(Cast::array($created));
    }
}
