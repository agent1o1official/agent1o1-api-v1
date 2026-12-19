<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_delete_status_update', category: 'linear')]
class LinearDeleteStatusUpdateNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Delete Project Update';
    }

    public function description(): string
    {
        return 'Deletes a project status update.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['update_id'],
            'properties' => [
                ...$this->credentialFields(),
                'update_id' => Field::text('Update id', 'The "id" of an update from List Project Updates or Create Project Update.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'update_id', 'The update id');

        $this->assertSucceeded($this->graphql($context, $config, 'mutation($id: String!) { projectUpdateDelete(id: $id) { success } }', ['id' => $id]), 'projectUpdateDelete', 'delete the project update');

        return ['deleted' => true, 'id' => $id];
    }
}
