<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_email_templates', category: 'kit')]
class KitListEmailTemplatesNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Email Templates';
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
        $templates = $this->listAll($context, $config, '/email_templates', 'email_templates', [], 1000);

        return ['templates' => array_map(fn (array $template): array => ['id' => $template['id'] ?? null, 'name' => $template['name'] ?? null, 'is_default' => $template['is_default'] ?? false], $templates), 'count' => count($templates)];
    }
}
