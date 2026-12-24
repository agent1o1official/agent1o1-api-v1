<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_send_draft', category: 'gmail')]
class GmailSendDraftNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Send Draft';
    }

    public function description(): string
    {
        return 'Sends a draft made earlier, for example by Create Draft.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['draft_id'],
            'properties' => [
                ...$this->credentialFields(),
                'draft_id' => Field::text('Draft ID', 'The "id" that Create Draft returned.', 'r-1234567890'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/users/me/drafts/send', $config, ['id' => Cast::string($config['draft_id'])]);
    }
}
