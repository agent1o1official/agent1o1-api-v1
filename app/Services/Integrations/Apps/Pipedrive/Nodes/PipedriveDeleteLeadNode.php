<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_delete_lead', category: 'pipedrive')]
class PipedriveDeleteLeadNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Delete Lead';
    }

    public function description(): string
    {
        return 'Deletes a lead. Pipedrive keeps it for 30 days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $this->pipedrive($context, $config, 'DELETE', "/leads/{$id}");

        return ['deleted' => true, 'id' => $id];
    }
}
