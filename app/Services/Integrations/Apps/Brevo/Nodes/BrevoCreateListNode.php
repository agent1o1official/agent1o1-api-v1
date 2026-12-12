<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_create_list', category: 'brevo')]
class BrevoCreateListNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Create List';
    }

    public function description(): string
    {
        return 'Creates a contact list in a folder.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name', 'folder_id'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Newsletter'),
                'folder_id' => Field::dynamic('Folder', 'brevo.folders', 'The folder to create it in.', 'Your lists', type: 'integer'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $name = $this->requiredString($config, 'name', 'The name');
        $created = (array) $this->brevo($context, $config, 'POST', '/contacts/lists', ['name' => $name, 'folderId' => $this->numericId($config, 'folder_id', 'The folder')]);

        return ['id' => $created['id'] ?? null, 'name' => $name];
    }
}
