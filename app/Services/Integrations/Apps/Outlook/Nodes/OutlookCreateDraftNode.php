<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_create_draft', category: 'outlook')]
class OutlookCreateDraftNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Create Draft';
    }

    public function description(): string
    {
        return 'Creates a draft email in the Drafts folder.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['to', 'subject', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'to' => Field::emails('To'),
                'cc' => Field::emails('Cc'),
                'subject' => Field::text('Subject'),
                'body' => Field::textarea('Body'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/me/messages', $config, [
            'subject' => $config['subject'],
            'body' => ['contentType' => 'Text', 'content' => $config['body']],
            'toRecipients' => $this->recipients($config['to']),
            'ccRecipients' => $this->recipients($config['cc'] ?? null),
        ]);
    }
}
