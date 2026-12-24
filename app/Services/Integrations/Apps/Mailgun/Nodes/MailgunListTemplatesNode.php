<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_list_templates', category: 'mailgun')]
class MailgunListTemplatesNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: List Templates';
    }

    public function description(): string
    {
        return 'Lists the email templates stored for the domain.';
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
                'domain' => Field::advanced(Field::text('Domain', 'Another domain of the account. Empty uses the connection\'s.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $domain = $this->domain($context, $config);
        $templates = $this->listAll($context, $config, "/v3/{$domain}/templates", [], $this->limit($config, 100), 100);

        return ['templates' => array_map(fn (array $template): array => ['name' => $template['name'] ?? null, 'description' => $template['description'] ?? null, 'created_at' => $template['createdAt'] ?? null], $templates), 'count' => count($templates)];
    }
}
