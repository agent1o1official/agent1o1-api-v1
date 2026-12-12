<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_templates', category: 'mailchimp')]
class MailchimpListTemplatesNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: List Templates';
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
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $templates = $this->listAll($context, $config, '/templates', 'templates', ['type' => 'user'], $this->limit($config, 50));

        return ['templates' => array_map(fn (array $template): array => ['id' => $template['id'] ?? null, 'name' => $template['name'] ?? null, 'type' => $template['type'] ?? null, 'category' => $template['category'] ?? null, 'created_at' => $template['date_created'] ?? null], $templates), 'count' => count($templates)];
    }
}
