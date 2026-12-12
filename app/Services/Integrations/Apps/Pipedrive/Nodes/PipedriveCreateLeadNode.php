<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_create_lead', category: 'pipedrive')]
class PipedriveCreateLeadNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Create Lead';
    }

    public function description(): string
    {
        return 'Creates a lead.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('Title', null, 'Inbound enquiry from Acme'),
                'person_id' => Field::advanced(Field::text('Person id', 'A number. A new lead needs a person or an organization.')),
                'org_id' => Field::advanced(Field::text('Organization id', 'A number.')),
                'value' => Field::advanced(Field::text('Value', 'A number.')),
                'currency' => Field::advanced(Field::text('Currency', 'A code like EUR.', 'EUR')),
                'expected_close_date' => Field::advanced(Field::text('Expected close', 'A day, like 2026-03-31.')),
                'owner_id' => $this->userField(),
                'custom_fields' => $this->customFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = [
            'title' => filled($config['title'] ?? null) ? trim(Cast::string($config['title'])) : null,
            'person_id' => $this->optionalId($config, 'person_id', 'The person'),
            'organization_id' => $this->optionalId($config, 'org_id', 'The organization'),
            'value' => $this->amount($config) === null ? null : ['amount' => $this->amount($config), 'currency' => strtoupper(trim(Cast::string($config['currency'] ?? ''))) ?: 'USD'],
            'expected_close_date' => $this->day($config, 'expected_close_date'),
            'owner_id' => $this->optionalId($config, 'owner_id', 'The owner'),
            ...$this->customFields($config),
        ];
        $created = (array) ($this->pipedrive($context, $config, 'POST', '/leads', [], $body)['data'] ?? []);

        return $this->shapeRecord(Cast::array($created));
    }
}
