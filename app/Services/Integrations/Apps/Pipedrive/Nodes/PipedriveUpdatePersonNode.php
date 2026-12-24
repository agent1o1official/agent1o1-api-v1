<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'pipedrive_update_person', category: 'pipedrive')]
class PipedriveUpdatePersonNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Update Person';
    }

    public function description(): string
    {
        return 'Changes a person. Only what is filled in changes.';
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
                'record_id' => Field::text('Person id', 'The id from a previous step (a number).'),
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
        $id = $this->numericId($config, 'record_id', 'The person');
        $body = array_filter([
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'email' => $this->contactList($config, 'emails', true),
            'phone' => $this->contactList($config, 'phones', false),
            'org_id' => $this->optionalId($config, 'org_id', 'The organization'),
            'owner_id' => $this->optionalId($config, 'owner_id', 'The owner'),
            ...$this->customFields($config),
        ], fn (mixed $value): bool => $value !== null);

        if ($body === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeRecord(Cast::array($this->pipedrive($context, $config, 'PUT', "/persons/{$id}", [], $body)['data'] ?? []));
    }
}
