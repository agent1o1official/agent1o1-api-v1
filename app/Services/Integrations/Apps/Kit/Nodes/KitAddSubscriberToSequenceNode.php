<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_add_subscriber_to_sequence', category: 'kit')]
class KitAddSubscriberToSequenceNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Add Subscriber to Sequence';
    }

    public function description(): string
    {
        return 'Starts a subscriber on an email sequence.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['sequence_id', 'subscriber'],
            'properties' => [
                ...$this->credentialFields(),
                'sequence_id' => Field::dynamic('Sequence', 'kit.sequences', 'Pick a sequence.', 'Welcome series', type: 'integer'),
                'subscriber' => Field::text('Subscriber', 'Their email address or Kit id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sequence = $this->numericId($config, 'sequence_id', 'The sequence');
        $value = trim(Cast::string($config['subscriber'] ?? ''));

        if (ctype_digit($value)) {
            $this->kit($context, $config, 'POST', "/sequences/{$sequence}/subscribers/{$value}");
        } else {
            $this->kit($context, $config, 'POST', "/sequences/{$sequence}/subscribers", ['email_address' => $this->email($config, 'subscriber')]);
        }

        return ['added' => true, 'sequence_id' => $sequence, 'subscriber' => $value];
    }
}
