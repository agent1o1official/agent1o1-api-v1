<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_list_drafts', category: 'gmail')]
class GmailListDraftsNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: List Drafts';
    }

    public function description(): string
    {
        return 'Lists drafts, optionally only those matching a Gmail search.';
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
                'query' => Field::text('Search', 'Gmail search, e.g. subject:invoice.'),
                'limit' => Field::integer('Max results', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $found = $this->get($context, '/users/me/drafts', $config, array_filter(['maxResults' => max(1, min(100, Cast::int($config['limit'] ?? 25))), 'q' => filled($config['query'] ?? null) ? trim(Cast::string($config['query'])) : null], fn (mixed $value): bool => $value !== null));
        $drafts = array_map(fn (array $draft): array => ['draft_id' => data_get($draft, 'id'), 'message_id' => data_get($draft, 'message.id'), 'thread_id' => data_get($draft, 'message.threadId')], array_values(array_filter((array) (data_get($found, 'drafts') ?? []), is_array(...))));

        return ['drafts' => $drafts, 'count' => count($drafts)];
    }
}
