<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'twilio_get_call', category: 'twilio')]
class TwilioGetCallNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: Get Call';
    }

    public function description(): string
    {
        return 'Gets a call by its SID: its status, length and price.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['call_sid'],
            'properties' => [
                ...$this->credentialFields(),
                'call_sid' => Field::text('Call SID', 'It starts with CA.', 'CA...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeCall(Cast::array($this->twilio($context, $config, 'GET', '/Calls/'.$this->sid($config, 'call_sid', 'Call SID', 'CA').'.json')));
    }
}
