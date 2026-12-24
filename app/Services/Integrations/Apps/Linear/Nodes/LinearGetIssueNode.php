<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'linear_get_issue', category: 'linear')]
class LinearGetIssueNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Get Issue';
    }

    public function description(): string
    {
        return 'Gets one issue by its identifier (ENG-123) or id.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue'],
            'properties' => [
                ...$this->credentialFields(),
                'issue' => Field::text('Issue', 'The identifier, e.g. ENG-123, or the issue id.', 'ENG-123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $issue = $this->requiredString($config, 'issue', 'The issue');

        $found = $this->graphql($context, $config, 'query($id: String!) { issue(id: $id) { '.self::ISSUE_FIELDS.' } }', ['id' => $issue])['issue'] ?? null;

        return is_array($found) ? $this->shapeIssue(Cast::array($found)) : throw new RuntimeException("Linear has no issue \"{$issue}\".");
    }
}
