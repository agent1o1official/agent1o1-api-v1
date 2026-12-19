<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_get_template', category: 'postmark')]
class PostmarkGetTemplateNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Template';
    }

    public function description(): string
    {
        return 'Reads a template: its subject and bodies, and the values it expects.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['template'],
            'properties' => [
                ...$this->credentialFields(),
                'template' => Field::dynamic('Template', 'postmark.templates', null, 'welcome', allowCustom: true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $template = (array) $this->postmark($context, $config, 'GET', '/templates/'.$this->pathPart($config, 'template', 'The template'));

        return ['id' => $template['TemplateId'] ?? null, 'name' => $template['Name'] ?? null, 'alias' => $template['Alias'] ?? null, 'subject' => $template['Subject'] ?? null, 'html' => $template['HtmlBody'] ?? null, 'text' => $template['TextBody'] ?? null, 'type' => $template['TemplateType'] ?? null, 'active' => $template['Active'] ?? null, 'associated_server_id' => $template['AssociatedServerId'] ?? null];
    }
}
