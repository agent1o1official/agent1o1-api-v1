<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

/**
 * Messages that carry a file. The same search as List Messages with
 * `has:attachment` added, so a flow can start on invoices, reports and
 * receipts and nothing else.
 */
#[AsNode(type: 'gmail_list_messages_with_attachments', category: 'gmail')]
class GmailListMessagesWithAttachmentsNode extends GmailListMessagesNode
{
    public function name(): string
    {
        return 'Gmail: List Messages With Attachments';
    }

    public function description(): string
    {
        return 'Lists messages that have a file attached, matching a query.';
    }

    public function execute(NodeContext $context, array $config): array
    {
        return parent::execute($context, [...$config, 'query' => trim('has:attachment '.Cast::string($config['query'] ?? ''))]);
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Gmail: New email with attachment';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when an email with a file attached arrives, with the files listed.';
    }
}
