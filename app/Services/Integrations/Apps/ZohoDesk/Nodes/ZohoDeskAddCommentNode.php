<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_add_comment', category: 'zoho_desk')]
class ZohoDeskAddCommentNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: Add Comment';
    }

    public function description(): string
    {
        return 'Adds a comment to a ticket: private for the team, or public so the customer sees it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['ticket_id', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'ticket_id' => Field::text('Ticket id', 'An id from a previous step (a long number).'),
                'content' => Field::textarea('Comment'),
                'public' => Field::advanced(Field::boolean('Visible to the customer', null, false)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'ticket_id', 'The ticket');
        $comment = $this->desk($context, $config, 'POST', "/tickets/{$id}/comments", [], ['content' => $this->requiredString($config, 'content', 'The comment'), 'isPublic' => (bool) ($config['public'] ?? false), 'contentType' => 'plainText']);

        return ['id' => isset($comment['id']) ? Cast::string($comment['id']) : null, 'ticket_id' => $id, 'public' => (bool) ($comment['isPublic'] ?? false), 'created_at' => $comment['commentedTime'] ?? null];
    }
}
