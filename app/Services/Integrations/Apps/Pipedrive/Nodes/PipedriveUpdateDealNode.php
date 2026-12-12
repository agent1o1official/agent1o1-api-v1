<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'pipedrive_update_deal', category: 'pipedrive')]
class PipedriveUpdateDealNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Update Deal';
    }

    public function description(): string
    {
        return 'Changes a deal. Only what is filled in changes.';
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
                'record_id' => Field::text('Deal id', 'The id from a previous step (a number).'),
                'title' => Field::text('Title', null, 'Acme annual plan'),
                'value' => Field::text('Value', 'A number.', '4800'),
                'currency' => Field::advanced(Field::text('Currency', 'A code like EUR. Empty uses the account\'s.', 'EUR')),
                'person_id' => Field::advanced(Field::text('Person id', 'A number, from a previous step.')),
                'org_id' => Field::advanced(Field::text('Organization id', 'A number, from a previous step.')),
                'pipeline_id' => Field::advanced(Field::dynamic('Pipeline', 'pipedrive.pipelines', null, 'Sales')),
                'stage_id' => Field::advanced(Field::dynamic('Stage', 'pipedrive.stages', null, 'Qualified', dependsOn: ['pipeline_id'])),
                'status' => Field::advanced(Field::select('Status', ['open' => 'Open', 'won' => 'Won', 'lost' => 'Lost'])),
                'expected_close_date' => Field::advanced(Field::text('Expected close', 'A day, like 2026-03-31.')),
                'probability' => Field::advanced(Field::integer('Probability (%)', null, null, 0, 100)),
                'owner_id' => $this->userField(),
                'custom_fields' => $this->customFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'record_id', 'The deal');
        $body = array_filter([
            'title' => filled($config['title'] ?? null) ? trim(Cast::string($config['title'])) : null,
            'value' => $this->amount($config),
            'currency' => filled($config['currency'] ?? null) ? strtoupper(trim(Cast::string($config['currency']))) : null,
            'person_id' => $this->optionalId($config, 'person_id', 'The person'),
            'org_id' => $this->optionalId($config, 'org_id', 'The organization'),
            'pipeline_id' => $this->optionalId($config, 'pipeline_id', 'The pipeline'),
            'stage_id' => $this->optionalId($config, 'stage_id', 'The stage'),
            'status' => in_array($config['status'] ?? null, ['open', 'won', 'lost'], true) ? $config['status'] : null,
            'expected_close_date' => $this->day($config, 'expected_close_date'),
            'probability' => is_numeric($config['probability'] ?? null) ? Cast::int($config['probability']) : null,
            'user_id' => $this->optionalId($config, 'owner_id', 'The owner'),
            ...$this->customFields($config),
        ], fn (mixed $value): bool => $value !== null);

        if ($body === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeRecord(Cast::array($this->pipedrive($context, $config, 'PUT', "/deals/{$id}", [], $body)['data'] ?? []));
    }
}
