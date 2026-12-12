<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_mail_move_message', category: 'zoho_mail')]
class ZohoMailMoveMessageNode extends AbstractZohoMailNode
{
    public function name(): string
    {
        return 'Zoho Mail: Move Message';
    }

    public function description(): string
    {
        return 'Moves a message to another folder.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['folder_id', 'message_id', 'destination_id'],
            'properties' => [
                ...$this->credentialFields(),
                'folder_id' => $this->folderField('From folder'),
                'message_id' => Field::text('Message id', 'From a previous step (a long number).'),
                'destination_id' => $this->folderField('To folder'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $folder = $this->numericId($config, 'folder_id', 'The folder');
        $id = $this->numericId($config, 'message_id', 'The message');
        $destination = $this->numericId($config, 'destination_id', 'The destination folder');

        $this->account($context, $config, 'PUT', '/updatemessage', [], ['mode' => 'moveMessage', 'messageId' => [$id], 'folderId' => $folder, 'destfolderId' => $destination]);

        return ['moved' => true, 'id' => $id, 'folder_id' => $destination];
    }
}
