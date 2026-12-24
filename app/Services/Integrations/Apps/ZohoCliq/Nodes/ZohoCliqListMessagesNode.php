<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/**
 * The latest messages of a channel or chat, as a reader and as a trigger. Cliq
 * bots and webhooks are set up in Cliq itself (a bot can post to the generic
 * Webhook trigger for instant delivery); this trigger polls the newest page and
 * the poll's own dedupe by message id decides what runs.
 */
#[AsNode(type: 'zoho_cliq_list_messages', category: 'zoho_cliq')]
class ZohoCliqListMessagesNode extends AbstractZohoCliqNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Zoho Cliq: List Messages';
    }

    public function description(): string
    {
        return 'Lists the latest messages of a channel or chat, newest first. As a trigger it starts the flow for each new one. Checked every few minutes.';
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
                'channel' => $this->channelField(),
                'chat_id' => Field::advanced(Field::text('Or a chat id', 'Used when no channel is chosen.')),
                'limit' => Field::integer('Max results', null, 25, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->readMessages($context, $config);
    }

    public function triggerName(): string
    {
        return 'Zoho Cliq: Message received';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a message is posted in a Zoho Cliq channel or chat. Checked every few minutes.';
    }

    protected function triggerItemsPath(): ?string
    {
        return 'messages';
    }

    public function triggerItemId(array $item): string
    {
        return Cast::string($item['id'] ?? '');
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'limit' => 100];
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
