<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Apps\Gmail\Concerns\ShapesGmailMessages;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_list_messages', category: 'gmail')]
class GmailListMessagesNode extends AbstractGmailNode implements SupportsTriggerMode
{
    use ActsAsTrigger;
    use ShapesGmailMessages;

    public function name(): string
    {
        return 'Gmail: List Messages';
    }

    public function description(): string
    {
        return 'Lists messages in the inbox matching a query.';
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
                'query' => Field::text('Search', 'Gmail search syntax, same as the Gmail search box.', 'from:boss@example.com is:unread newer_than:1d'),
                'label_ids' => Field::dynamic('Only in labels', 'gmail.labels', 'Only messages with all of these labels. Leave empty for the whole mailbox.', multiple: true, type: 'array'),
                'include_spam_trash' => Field::advanced(Field::boolean('Include spam and trash')),
                'max_results' => Field::integer('Max results', null, 10, 1, 500),
                'page_token' => Field::advanced(Field::text('Page token', 'Carry on from the page a previous list ended with.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $query = http_build_query(array_filter([
            'q' => $config['query'] ?? '',
            'maxResults' => $config['max_results'] ?? 10,
            'includeSpamTrash' => ($config['include_spam_trash'] ?? false) ? 'true' : null,
            'pageToken' => $config['page_token'] ?? null,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));

        // The label parameter repeats (`labelIds=A&labelIds=B`): Gmail ignores PHP's `labelIds[0]=A`.
        foreach (array_values(array_filter((array) ($config['label_ids'] ?? []))) as $label) {
            $query .= '&labelIds='.rawurlencode(Cast::string($label));
        }

        return $this->get($context, '/users/me/messages?'.ltrim($query, '&'), $config);
    }

    /**
     * Where the item list sits in execute()'s output.
     */
    protected function triggerItemsPath(): ?string
    {
        return 'messages';
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Gmail: New email';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when a new email matching the search arrives.';
    }

    /**
     * Read a wider page than the node's default, so a burst between two polls
     * isn't cut off.
     */
    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'max_results' => max(Cast::int($config['max_results'] ?? 0), 100)];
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

    /**
     * The list call returns only ids: fetch each new message so the run has
     * its headers, body text and attachments to work with.
     */
    public function expandTriggerItem(NodeContext $context, array $config, array $item): array
    {
        return $this->flatMessage($this->get($context, '/users/me/messages/'.rawurlencode(Cast::string($item['id'])).'?format=full', $config));
    }
}
