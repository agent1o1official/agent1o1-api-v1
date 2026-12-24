<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_mail_search_messages', category: 'zoho_mail')]
class ZohoMailSearchMessagesNode extends AbstractZohoMailNode
{
    public function name(): string
    {
        return 'Zoho Mail: Search Messages';
    }

    public function description(): string
    {
        return 'Finds messages by sender, subject or words in the text.';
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
                'from' => Field::text('From contains'),
                'subject' => Field::text('Subject contains'),
                'text' => Field::advanced(Field::text('Anywhere in the message')),
                'limit' => Field::integer('Max results', null, 25, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $parts = array_filter([
            filled($config['from'] ?? null) ? 'from:'.trim(Cast::string($config['from'])) : null,
            filled($config['subject'] ?? null) ? 'subject:'.trim(Cast::string($config['subject'])) : null,
            filled($config['text'] ?? null) ? 'content:'.trim(Cast::string($config['text'])) : null,
        ]);

        if ($parts === []) {
            throw new InvalidArgumentException('Give at least one thing to search by.');
        }

        $messages = $this->listAll($context, $config, '/messages/search', ['searchKey' => implode('::', $parts)], $this->limit($config, 25, 200));

        return ['messages' => array_map($this->shapeMessage(...), Cast::rows($messages)), 'count' => count($messages)];
    }
}
