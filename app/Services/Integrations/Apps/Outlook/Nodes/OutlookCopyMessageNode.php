<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_copy_message', category: 'outlook')]
class OutlookCopyMessageNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Copy Message to Folder';
    }

    public function description(): string
    {
        return 'Puts a copy of a message in another folder. The original stays where it is.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'folder'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'folder' => Field::dynamic('Copy to folder', 'outlook.folders', 'A folder, or a well-known name: inbox, archive, junkemail, deleteditems.', 'archive'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $copy = $this->post($context, '/me/messages/'.$this->pathId($config, 'message_id', 'The message').'/copy', $config, ['destinationId' => $this->requiredText($config, 'folder', 'The folder')]);

        return ['copied' => true, 'message_id' => $copy['id'] ?? null, 'original_id' => trim(Cast::string($config['message_id'])), 'folder_id' => $copy['parentFolderId'] ?? null];
    }
}
