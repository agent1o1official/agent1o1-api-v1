<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_delete_initiative', category: 'linear')]
class LinearDeleteInitiativeNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Delete Initiative';
    }

    public function description(): string
    {
        return 'Deletes an initiative. Its projects stay.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['initiative'],
            'properties' => [
                ...$this->credentialFields(),
                'initiative' => Field::dynamic('Initiative', 'linear.initiatives', 'Pick an initiative, or give its name or id.', 'Grow EMEA'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resolveId($context, $config, 'initiative', $this->requiredString($config, 'initiative', 'The initiative'));

        $this->assertSucceeded($this->graphql($context, $config, 'mutation($id: String!) { initiativeDelete(id: $id) { success } }', ['id' => $id]), 'initiativeDelete', 'delete the initiative');

        return ['deleted' => true, 'id' => $id];
    }
}
