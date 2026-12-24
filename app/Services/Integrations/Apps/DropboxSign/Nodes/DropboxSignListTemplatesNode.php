<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DropboxSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'dropbox_sign_list_templates', category: 'dropbox_sign')]
class DropboxSignListTemplatesNode extends AbstractDropboxSignNode
{
    public function name(): string
    {
        return 'Dropbox Sign: List Templates';
    }

    public function description(): string
    {
        return 'Lists your Dropbox Sign templates with their IDs and the roles each expects, to pick the one to send.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'search' => Field::text('Search', 'Words in the template’s title.'),
                'limit' => Field::integer('Most templates', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = $this->call($context, $config, 'GET', self::API_URL.'/template/list', query: [
            'page_size' => max(1, min(100, Cast::int($config['limit'] ?? 25))),
            'query' => filled($config['search'] ?? null) ? 'title:'.trim(Cast::string($config['search'])) : null,
        ]);

        $templates = array_map(fn (mixed $template): array => [
            'template_id' => data_get($template, 'template_id'),
            'title' => data_get($template, 'title'),
            'message' => data_get($template, 'message'),
            'roles' => array_values(array_filter(array_map(fn (mixed $role): string => Cast::string(data_get($role, 'name')), (array) (data_get($template, 'signer_roles') ?? [])))),
            'is_creator' => (bool) (data_get($template, 'is_creator') ?? false),
        ], (array) ($body['templates'] ?? []));

        return ['templates' => $templates, 'count' => count($templates)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'templates' => ['title' => 'Templates', 'description' => 'Each: template_id, title, message and the roles it expects.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
