<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/**
 * The newest messages of a folder (the inbox when none is chosen), as a reader and
 * as a trigger. Zoho Mail has no way to register a push through its API, so a poll
 * reads the newest page and the poll's own dedupe by message id decides what runs.
 */
#[AsNode(type: 'zoho_mail_list_new_messages', category: 'zoho_mail')]
class ZohoMailListNewMessagesNode extends AbstractZohoMailNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Zoho Mail: List New Messages';
    }

    public function description(): string
    {
        return 'Lists the newest messages of a folder, newest first. As a trigger it starts the flow for each new one. Checked every few minutes.';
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
                'folder_id' => Field::advanced($this->folderField()),
                'unread_only' => Field::advanced(Field::boolean('Unread only', null, false)),
                'limit' => Field::integer('Max results', null, 25, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $messages = $this->listAll($context, $config, '/messages/view', array_filter([
            'folderId' => $this->optionalId($config, 'folder_id', 'The folder'),
            'status' => ($config['unread_only'] ?? false) ? 'unread' : null,
            'sortBy' => 'date',
            'sortorder' => 'false',
        ], fn (mixed $value): bool => $value !== null), $this->limit($config, 25, 200));

        return ['messages' => array_map($this->shapeMessage(...), Cast::rows($messages)), 'count' => count($messages)];
    }

    public function triggerName(): string
    {
        return 'Zoho Mail: New mail';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a new message arrives in a Zoho Mail folder. Checked every few minutes.';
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
