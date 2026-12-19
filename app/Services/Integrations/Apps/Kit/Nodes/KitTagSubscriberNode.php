<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_tag_subscriber', category: 'kit')]
class KitTagSubscriberNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Tag Subscriber';
    }

    public function description(): string
    {
        return 'Puts a tag on a subscriber, adding them to Kit first if the email is new.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['tag_id', 'subscriber'],
            'properties' => [
                ...$this->credentialFields(),
                'tag_id' => $this->tagField(),
                'subscriber' => Field::text('Subscriber', 'Their email address or Kit id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tag = $this->numericId($config, 'tag_id', 'The tag');
        $value = trim(Cast::string($config['subscriber'] ?? ''));

        // An email goes straight in (Kit makes the subscriber if needed); an id is tagged as it is.
        if (ctype_digit($value)) {
            $this->kit($context, $config, 'POST', "/tags/{$tag}/subscribers/{$value}");
        } else {
            $this->kit($context, $config, 'POST', "/tags/{$tag}/subscribers", ['email_address' => $this->email($config, 'subscriber')]);
        }

        return ['tagged' => true, 'tag_id' => $tag, 'subscriber' => $value];
    }
}
