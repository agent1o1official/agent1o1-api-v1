<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_delete_issue_relation', category: 'linear')]
class LinearDeleteIssueRelationNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Delete Issue Relation';
    }

    public function description(): string
    {
        return 'Removes a relation between two issues.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['relation_id'],
            'properties' => [
                ...$this->credentialFields(),
                'relation_id' => Field::text('Relation id', 'The "id" of a relation from List Issue Relations.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'relation_id', 'The relation id');

        $this->assertSucceeded($this->graphql($context, $config, 'mutation($id: String!) { issueRelationDelete(id: $id) { success } }', ['id' => $id]), 'issueRelationDelete', 'delete the relation');

        return ['deleted' => true, 'id' => $id];
    }
}
