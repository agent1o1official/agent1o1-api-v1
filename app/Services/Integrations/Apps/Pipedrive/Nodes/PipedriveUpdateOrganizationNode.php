<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'pipedrive_update_organization', category: 'pipedrive')]
class PipedriveUpdateOrganizationNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Update Organization';
    }

    public function description(): string
    {
        return 'Changes a organization. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'record_id' => Field::text('Organization id', 'The id from a previous step (a number).'),
                'name' => Field::text('Name', null, 'Acme Inc.'),
                'address' => Field::advanced(Field::text('Address')),
                'owner_id' => $this->userField(),
                'custom_fields' => $this->customFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'record_id', 'The organization');
        $body = array_filter([
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'address' => filled($config['address'] ?? null) ? trim(Cast::string($config['address'])) : null,
            'owner_id' => $this->optionalId($config, 'owner_id', 'The owner'),
            ...$this->customFields($config),
        ], fn (mixed $value): bool => $value !== null);

        if ($body === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeRecord(Cast::array($this->pipedrive($context, $config, 'PUT', "/organizations/{$id}", [], $body)['data'] ?? []));
    }
}
