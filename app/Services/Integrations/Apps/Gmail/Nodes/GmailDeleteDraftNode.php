<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_delete_draft', category: 'gmail')]
class GmailDeleteDraftNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Delete Draft';
    }

    public function description(): string
    {
        return 'Deletes a draft. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['draft_id'],
            'properties' => [
                ...$this->credentialFields(),
                'draft_id' => Field::text('Draft id', 'From List Drafts or Create Draft.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->delete($context, '/users/me/drafts/'.$this->pathId($config, 'draft_id', 'The draft'), $config);

        return ['deleted' => true, 'draft_id' => trim(Cast::string($config['draft_id']))];
    }
}
