<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Apps\Gmail\Concerns\BuildsMimeMessage;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_update_draft', category: 'gmail')]
class GmailUpdateDraftNode extends AbstractGmailNode
{
    use BuildsMimeMessage;

    public function name(): string
    {
        return 'Gmail: Update Draft';
    }

    public function description(): string
    {
        return 'Replaces a draft\'s recipients, subject and body.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['draft_id', 'to', 'subject', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'draft_id' => Field::text('Draft id', 'From List Drafts or Create Draft.'),
                'to' => Field::emails('To'),
                'cc' => Field::emails('Cc'),
                'bcc' => Field::emails('Bcc'),
                'subject' => Field::text('Subject'),
                'body' => Field::textarea('Body'),
                'is_html' => Field::boolean('Write as HTML', 'Treat the body as HTML instead of plain text.'),
                'attachments' => Field::json('Attachments', 'A list of files: {"filename": "report.csv", "content": "a,b", "mime_type": "text/csv"}. Use "content_base64" for binary files.', 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $raw = $this->rawMessage([
            'To' => $this->addressList($config['to']),
            'Cc' => $this->addressList($config['cc'] ?? ''),
            'Bcc' => $this->addressList($config['bcc'] ?? ''),
            'Subject' => Cast::string($config['subject']),
        ], Cast::string($config['body']), (bool) ($config['is_html'] ?? false), Cast::rows($config['attachments'] ?? []));

        $draft = $this->put($context, '/users/me/drafts/'.$this->pathId($config, 'draft_id', 'The draft'), $config, ['message' => ['raw' => $raw]]);

        return ['updated' => true, 'draft_id' => data_get($draft, 'id') ?? data_get($config, 'draft_id'), 'message_id' => data_get($draft, 'message.id')];
    }
}
