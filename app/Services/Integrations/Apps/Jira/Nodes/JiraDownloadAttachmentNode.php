<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'jira_download_attachment', category: 'jira')]
class JiraDownloadAttachmentNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Download Attachment';
    }

    public function description(): string
    {
        return 'Downloads a file attached to an issue as base64 (and as text when it is a text file).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['attachment_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'attachment_id' => Field::text('Attachment id', 'The "id" of an attachment from Get Issue.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'attachment_id', 'The attachment id');
        $meta = $this->request($context, $config, 'GET', '/attachment/'.rawurlencode($id));

        if (Cast::int($meta['size'] ?? 0) > self::MAX_FILE_BYTES) {
            throw new RuntimeException('The attachment is larger than 10 MB.');
        }

        $response = $this->http($this->accessToken($context, $config))->accept('*/*')->get($this->url($context, $config, '/attachment/content/'.rawurlencode($id)));
        $this->assertOk($response, 'attachment content');

        $bytes = $response->body();
        $mime = Cast::string($meta['mimeType'] ?? '');

        return [
            ...$this->shapeAttachment(Cast::array($meta)),
            'content_base64' => base64_encode($bytes),
            'content' => str_starts_with($mime, 'text/') || $mime === 'application/json' ? $bytes : null,
        ];
    }
}
