<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_list_messages', category: 'outlook')]
class OutlookListMessagesNode extends AbstractOutlookNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Outlook: List Messages';
    }

    public function description(): string
    {
        return 'Lists messages in a mail folder (the inbox by default), newest first.';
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
                'folder' => Field::dynamic('Folder', 'outlook.folders', 'A folder, or a well-known name: inbox, archive, junkemail, deleteditems.', 'inbox'),
                'search' => Field::text('Search', 'Free-text search across subject, body and sender.', 'invoice'),
                'received_after' => Field::datetime('Received after', 'Ignored when Search is set.'),
                'max_results' => Field::integer('Max results', null, 10, 1, 50),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $query = [
            '$top' => min(Cast::int($config['max_results'] ?? 10), 50),
            '$select' => 'id,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,webLink,isRead,categories',
        ];

        // Graph doesn't allow $search together with $filter or $orderby.
        if (filled($config['search'] ?? null)) {
            $query['$search'] = '"'.str_replace('"', '', Cast::string($config['search'])).'"';
        } else {
            $query['$orderby'] = 'receivedDateTime desc';

            if (filled($config['received_after'] ?? null)) {
                $query['$filter'] = 'receivedDateTime ge '.now()->parse(Cast::string($config['received_after']))->utc()->format('Y-m-d\\TH:i:s\\Z');
            }
        }

        $folder = rawurlencode(Cast::string($config['folder'] ?? 'inbox'));

        return $this->get($context, "/me/mailFolders/{$folder}/messages", $config, $query);
    }

    /**
     * Where the item list sits in execute()'s output.
     */
    protected function triggerItemsPath(): ?string
    {
        return 'value';
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Outlook: New email';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when a new email arrives in the folder.';
    }

    /**
     * Read a wider page than the node's default, so a burst between two polls
     * isn't cut off.
     */
    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'max_results' => 50];
    }

    /**
     * Newest first.
     */
    public function triggerListsNewestFirst(): bool
    {
        return true;
    }

    /**
     * The default minutes between polls when used as a trigger.
     */
    public function triggerPollMinutes(): int
    {
        return 1;
    }
}
