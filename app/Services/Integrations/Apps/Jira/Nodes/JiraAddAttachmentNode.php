<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'jira_add_attachment', category: 'jira')]
class JiraAddAttachmentNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Add Attachment';
    }

    public function description(): string
    {
        return 'Attaches a file to an issue, from text or from base64 content (for example from a Drive or Gmail step).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue', 'filename'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
                'filename' => Field::text('File name', null, 'report.txt'),
                'content' => Field::textarea('Text content', 'The file as text. Use this or the base64 content.'),
                'content_base64' => Field::textarea('Base64 content', 'The file as base64, e.g. from a Gmail attachment step.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $name = $this->requiredString($config, 'filename', 'The file name');
        $base64 = trim(Cast::string($config['content_base64'] ?? ''));

        $bytes = $base64 !== '' ? base64_decode($base64, true) : Cast::string($config['content'] ?? '');

        if ($bytes === false || $bytes === '') {
            throw new InvalidArgumentException($base64 !== '' ? 'The base64 content could not be decoded.' : 'Give the file as text or base64.');
        }

        if (strlen($bytes) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('The file is larger than 10 MB.');
        }

        $response = $this->http($this->accessToken($context, $config))
            ->withHeaders(['X-Atlassian-Token' => 'no-check'])
            ->attach('file', $bytes, $name)
            ->post($this->url($context, $config, '/issue/'.rawurlencode($this->issueKey($config)).'/attachments'));

        $this->assertOk($response, 'attachments');

        $attachments = array_values(array_map(fn (array $file): array => $this->shapeAttachment(Cast::array($file)), array_filter((array) $response->json(), is_array(...))));

        return ['attachments' => $attachments, 'count' => count($attachments)];
    }
}
