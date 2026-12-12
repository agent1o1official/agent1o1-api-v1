<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_list_templates', category: 'brevo')]
class BrevoListTemplatesNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: List Email Templates';
    }

    public function description(): string
    {
        return 'Lists the transactional email templates.';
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
        $templates = $this->listAll($context, $config, '/smtp/templates', 'templates', ['templateStatus' => 'true'], 1000, 100);

        return ['templates' => array_map(fn (array $template): array => ['id' => $template['id'] ?? null, 'name' => $template['name'] ?? null, 'subject' => $template['subject'] ?? null, 'active' => $template['isActive'] ?? null], $templates), 'count' => count($templates)];
    }
}
