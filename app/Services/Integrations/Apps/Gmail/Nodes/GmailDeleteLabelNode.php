<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_delete_label', category: 'gmail')]
class GmailDeleteLabelNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Delete Label';
    }

    public function description(): string
    {
        return 'Deletes a label and takes it off every message. The messages stay. Built-in labels can\'t be deleted.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['label_id'],
            'properties' => [
                ...$this->credentialFields(),
                'label_id' => Field::dynamic('Label', 'gmail.labels', null, 'Clients'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->delete($context, '/users/me/labels/'.$this->pathId($config, 'label_id', 'The label'), $config);

        return ['deleted' => true, 'label_id' => trim(Cast::string($config['label_id']))];
    }
}
