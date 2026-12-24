<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_delete_organization', category: 'pipedrive')]
class PipedriveDeleteOrganizationNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: Delete Organization';
    }

    public function description(): string
    {
        return 'Deletes a organization. Pipedrive keeps it for 30 days.';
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
                'record_id' => Field::text('Organization id', 'The id from a previous step (a number).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'record_id', 'The organization');

        $this->pipedrive($context, $config, 'DELETE', "/organizations/{$id}");

        return ['deleted' => true, 'id' => $id];
    }
}
