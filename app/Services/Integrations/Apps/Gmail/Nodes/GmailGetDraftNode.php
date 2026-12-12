<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Apps\Gmail\Concerns\ShapesGmailMessages;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_get_draft', category: 'gmail')]
class GmailGetDraftNode extends AbstractGmailNode
{
    use ShapesGmailMessages;

    public function name(): string
    {
        return 'Gmail: Get Draft';
    }

    public function description(): string
    {
        return 'Reads a draft: recipients, subject and text.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        $draft = $this->get($context, '/users/me/drafts/'.$this->pathId($config, 'draft_id', 'The draft').'?format=full', $config);

        return ['draft_id' => $draft['id'] ?? $config['draft_id'], ...$this->flatMessage(Cast::array($draft['message'] ?? []))];
    }
}
