<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_create_broadcast', category: 'kit')]
class KitCreateBroadcastNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Create Broadcast';
    }

    public function description(): string
    {
        return 'Writes a broadcast email. Without a send time it stays a draft; with one it is scheduled and will go to real people.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subject', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'subject' => Field::text('Subject', null, 'March news'),
                'content' => Field::textarea('Content (HTML)', 'The email body. Kit adds the unsubscribe link.'),
                'preview_text' => Field::advanced(Field::text('Preview text')),
                'description' => Field::advanced(Field::text('Internal description')),
                'send_at' => Field::datetime('Send at', 'Leave empty to keep it as a draft.'),
                'tag_ids' => Field::advanced(Field::list('Only send to people with these tag ids', 'Leave empty to send to all subscribers.', '123')),
                'public' => Field::advanced(Field::boolean('Publish on your Kit page')),
                'email_template_id' => Field::advanced(Field::dynamic('Template', 'kit.templates', null, 'Default', type: 'integer')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeBroadcast(Cast::array(data_get((array) $this->kit($context, $config, 'POST', '/broadcasts', $this->broadcastBody($config)), 'broadcast') ?? []));
    }
}
