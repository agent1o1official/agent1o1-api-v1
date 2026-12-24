<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DocuSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'docusign_list_templates', category: 'docusign')]
class DocuSignListTemplatesNode extends AbstractDocuSignNode
{
    public function name(): string
    {
        return 'DocuSign: List Templates';
    }

    public function description(): string
    {
        return 'Lists your DocuSign templates with their IDs, to pick the one to send.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->accountFields(),
                'search' => Field::text('Search', 'Words in the template’s name.'),
                'limit' => Field::integer('Most templates', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = $this->call($context, $config, 'GET', $this->root($context, $config).'/templates', query: [
            'search_text' => filled($config['search'] ?? null) ? trim(Cast::string($config['search'])) : null,
            'count' => max(1, min(100, Cast::int($config['limit'] ?? 25))),
            'include' => 'recipients',
        ]);

        $templates = array_map(fn (mixed $template): array => [
            'template_id' => data_get($template, 'templateId'),
            'name' => data_get($template, 'name'),
            'description' => data_get($template, 'description'),
            'roles' => array_values(array_filter(array_map(fn (mixed $signer): string => Cast::string(data_get($signer, 'roleName')), (array) (data_get($template, 'recipients.signers') ?? [])))),
            'updated_at' => data_get($template, 'lastModified'),
        ], (array) ($body['envelopeTemplates'] ?? []));

        return ['templates' => $templates, 'count' => count($templates)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'templates' => ['title' => 'Templates', 'description' => 'Each: template_id, name, description and the roles it expects.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
