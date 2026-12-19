<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_list_templates', category: 'postmark')]
class PostmarkListTemplatesNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: List Templates';
    }

    public function description(): string
    {
        return 'Lists the email templates and layouts with their ids and aliases.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'limit' => Field::integer('Max results', null, 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $templates = $this->listAll($context, $config, '/templates', 'Templates', [], $this->limit($config, 100), 100);

        return ['templates' => array_map(fn (array $template): array => ['id' => $template['TemplateId'] ?? null, 'name' => $template['Name'] ?? null, 'alias' => $template['Alias'] ?? null, 'type' => $template['TemplateType'] ?? null, 'active' => $template['Active'] ?? null], $templates), 'count' => count($templates)];
    }
}
