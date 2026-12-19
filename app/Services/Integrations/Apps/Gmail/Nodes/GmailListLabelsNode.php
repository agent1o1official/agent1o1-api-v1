<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_list_labels', category: 'gmail')]
class GmailListLabelsNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: List Labels';
    }

    public function description(): string
    {
        return "Lists all labels in the user's mailbox.";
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, '/users/me/labels', $config);
    }
}
