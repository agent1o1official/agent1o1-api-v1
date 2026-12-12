<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'trello_add_attachment', category: 'trello')]
class TrelloAddAttachmentNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Attach Link to Card';
    }

    public function description(): string
    {
        return 'Attaches a web address to a card.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['card_id', 'url'],
            'properties' => [
                ...$this->credentialFields(),
                'card_id' => Field::text('Card', 'The card id, from Create Card or List Cards.', '5f1c2b3a4d5e6f7a8b9c0d1e'),
                'url' => Field::text('Link', null, 'https://example.com/brief.pdf'),
                'name' => Field::advanced(Field::text('Name')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->id($config, 'card_id', 'The card');
        $url = $this->requiredString($config, 'url', 'The link');

        if (! preg_match('~^https?://~i', $url)) {
            throw new InvalidArgumentException('The link must start with http:// or https://.');
        }

        $file = $this->trello($context, $config, 'POST', "/cards/{$id}/attachments", [], ['url' => $url, 'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null]);

        return ['id' => $file['id'] ?? null, 'card_id' => $id, 'name' => $file['name'] ?? null, 'url' => $file['url'] ?? $url];
    }
}
