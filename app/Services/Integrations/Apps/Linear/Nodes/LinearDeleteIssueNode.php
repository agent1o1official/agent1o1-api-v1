<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_delete_issue', category: 'linear')]
class LinearDeleteIssueNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Delete Issue';
    }

    public function description(): string
    {
        return 'Deletes an issue. Without "Delete for good" it goes to Linear\'s trash for a while; with it, it is gone at once.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue'],
            'properties' => [
                ...$this->credentialFields(),
                'issue' => Field::text('Issue', 'The identifier, e.g. ENG-123, or the issue id.', 'ENG-123'),
                'permanent' => Field::boolean('Delete for good', 'Skip the trash. This cannot be undone.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->issueId($context, $config, $config['issue'] ?? null);

        $data = $this->graphql($context, $config, 'mutation($id: String!, $permanent: Boolean) { issueDelete(id: $id, permanentlyDelete: $permanent) { success } }', ['id' => $id, 'permanent' => ($config['permanent'] ?? false) === true ? true : null]);
        $this->assertSucceeded($data, 'issueDelete', 'delete the issue');

        return ['deleted' => true, 'id' => $id];
    }
}
