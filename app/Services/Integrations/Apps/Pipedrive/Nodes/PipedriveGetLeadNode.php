<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_get_lead', category: 'pipedrive')]
class PipedriveGetLeadNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Get Lead';
    }

    public function description(): string
    {
        return 'Reads a lead. Says whether it exists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'record_id' => Field::text('Lead id', 'The lead id (a UUID).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->leadId($config);
        $response = $this->pipedriveResponse($context, $config, 'GET', "/leads/{$id}");

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return [...$this->shapeRecord(Cast::array($response->json('data'))), 'found' => true];
    }
}
