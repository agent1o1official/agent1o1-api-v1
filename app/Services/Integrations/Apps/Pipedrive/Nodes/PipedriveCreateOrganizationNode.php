<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_create_organization', category: 'pipedrive')]
class PipedriveCreateOrganizationNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Create Organization';
    }

    public function description(): string
    {
        return 'Creates a organization.';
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
                'name' => Field::text('Name', null, 'Acme Inc.'),
                'address' => Field::advanced(Field::text('Address')),
                'owner_id' => $this->userField(),
                'custom_fields' => $this->customFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = [
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'address' => filled($config['address'] ?? null) ? trim(Cast::string($config['address'])) : null,
            'owner_id' => $this->optionalId($config, 'owner_id', 'The owner'),
            ...$this->customFields($config),
        ];
        $created = (array) ($this->pipedrive($context, $config, 'POST', '/organizations', [], $body)['data'] ?? []);

        return $this->shapeRecord(Cast::array($created));
    }
}
