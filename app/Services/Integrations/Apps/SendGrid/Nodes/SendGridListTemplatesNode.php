<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_list_templates', category: 'sendgrid')]
class SendGridListTemplatesNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: List Templates';
    }

    public function description(): string
    {
        return 'Lists the dynamic email templates.';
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
        $found = (array) $this->sendgrid($context, $config, 'GET', '/templates', query: ['generations' => 'dynamic', 'page_size' => 200]);
        $templates = array_map(fn (array $template): array => ['id' => $template['id'] ?? null, 'name' => $template['name'] ?? null, 'updated_at' => $template['updated_at'] ?? null], array_values(array_filter((array) ($found['result'] ?? $found['templates'] ?? []), is_array(...))));

        return ['templates' => $templates, 'count' => count($templates)];
    }
}
