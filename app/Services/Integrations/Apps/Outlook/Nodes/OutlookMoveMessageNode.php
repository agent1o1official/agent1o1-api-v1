<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_move_message', category: 'outlook')]
class OutlookMoveMessageNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Move Message';
    }

    public function description(): string
    {
        return 'Moves a message to another folder, e.g. archive.';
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
                'folder' => Field::dynamic('Move to folder', 'outlook.folders', 'A folder, or a well-known name: inbox, archive, junkemail, deleteditems.', 'archive'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/me/messages/'.rawurlencode(Cast::string($config['message_id'])).'/move', $config, [
            'destinationId' => $config['folder'],
        ]);
    }
}
