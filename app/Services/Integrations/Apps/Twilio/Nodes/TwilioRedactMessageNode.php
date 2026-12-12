<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'twilio_redact_message', category: 'twilio')]
class TwilioRedactMessageNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: Redact Message';
    }

    public function description(): string
    {
        return 'Blanks the text of a message in Twilio\'s records and keeps the record itself (for privacy requests).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_sid'],
            'properties' => [
                ...$this->credentialFields(),
                'message_sid' => Field::text('Message SID', 'It starts with SM or MM.', 'SM...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sid = trim(Cast::string($config['message_sid'] ?? ''));

        if (preg_match('/^(SM|MM)[0-9a-f]{32}$/i', $sid) !== 1) {
            throw new InvalidArgumentException('The message SID starts with SM or MM and has 34 characters.');
        }

        return $this->shapeMessage(Cast::array($this->twilio($context, $config, 'POST', "/Messages/{$sid}.json", ['Body' => ''])));
    }
}
