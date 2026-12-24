<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'postmark_send_batch', category: 'postmark')]
class PostmarkSendBatchNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Send Batch';
    }

    public function description(): string
    {
        return 'Sends up to 500 different emails in one call and says which went and which were refused.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['messages'],
            'properties' => [
                ...$this->credentialFields(),
                'messages' => Field::json('Messages (JSON list)', 'A list of {"From", "To", "Subject", "HtmlBody" or "TextBody"} objects.', 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $messages = array_values($this->decoded($config['messages'] ?? null, 'The messages') ?? []);

        if ($messages === [] || count($messages) > 500) {
            throw new InvalidArgumentException('Give between 1 and 500 messages.');
        }

        foreach ($messages as $index => $message) {
            $number = $index + 1;

            if (! is_array($message) || blank($message['From'] ?? null) || blank($message['To'] ?? null) || blank($message['Subject'] ?? null) || (blank($message['HtmlBody'] ?? null) && blank($message['TextBody'] ?? null))) {
                throw new InvalidArgumentException("Message {$number} needs From, To, Subject and HtmlBody or TextBody.");
            }
        }

        $results = (array) $this->postmark($context, $config, 'POST', '/email/batch', $messages);
        $ids = [];
        $failed = [];

        foreach (array_values($results) as $index => $result) {
            if (is_array($result) && Cast::int($result['ErrorCode'] ?? 0) === 0) {
                $ids[] = $result['MessageID'] ?? null;
            } else {
                $failed[] = ['position' => $index + 1, 'error' => is_array($result) ? ($result['Message'] ?? 'Refused') : 'Refused'];
            }
        }

        return ['sent' => count($ids), 'message_ids' => $ids, 'failed' => $failed];
    }
}
