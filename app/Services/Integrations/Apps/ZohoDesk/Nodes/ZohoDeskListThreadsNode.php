<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_list_threads', category: 'zoho_desk')]
class ZohoDeskListThreadsNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: List Conversation';
    }

    public function description(): string
    {
        return 'Lists the messages of a ticket (customer mails, agent replies, forwards), oldest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['ticket_id'],
            'properties' => [
                ...$this->credentialFields(),
                'ticket_id' => Field::text('Ticket id', 'An id from a previous step (a long number).'),
                'limit' => Field::integer('Max results', null, 50, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $threads = $this->listAll($context, $config, '/tickets/'.$this->numericId($config, 'ticket_id', 'The ticket').'/threads', [], $this->limit($config, 50, 200));

        return ['threads' => array_map(fn (array $thread): array => ['id' => isset($thread['id']) ? Cast::string($thread['id']) : null, 'direction' => $thread['direction'] ?? null, 'channel' => $thread['channel'] ?? null, 'summary' => $thread['summary'] ?? null, 'from' => data_get($thread, 'author.email') ?? $thread['fromEmailAddress'] ?? null, 'author' => data_get($thread, 'author.name'), 'created_at' => $thread['createdTime'] ?? null], $threads), 'count' => count($threads)];
    }
}
