<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_templates', category: 'klaviyo')]
class KlaviyoListTemplatesNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Email Templates';
    }

    public function description(): string
    {
        return 'Lists the account\'s email templates.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        [$templates] = $this->listAll($context, $config, '/templates', [], 1000, 10);

        return ['templates' => array_map(fn (array $template): array => ['id' => $template['id'] ?? null, 'name' => data_get($template, 'attributes.name'), 'editor_type' => data_get($template, 'attributes.editor_type'), 'updated_at' => data_get($template, 'attributes.updated')], $templates), 'count' => count($templates)];
    }
}
