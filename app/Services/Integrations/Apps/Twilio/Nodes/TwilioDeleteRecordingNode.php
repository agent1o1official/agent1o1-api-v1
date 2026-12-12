<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'twilio_delete_recording', category: 'twilio')]
class TwilioDeleteRecordingNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: Delete Recording';
    }

    public function description(): string
    {
        return 'Deletes a call recording. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['recording_sid'],
            'properties' => [
                ...$this->credentialFields(),
                'recording_sid' => Field::text('Recording SID', 'It starts with RE.', 'RE...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sid = $this->sid($config, 'recording_sid', 'Recording SID', 'RE');

        $this->twilio($context, $config, 'DELETE', "/Recordings/{$sid}.json");

        return ['deleted' => true, 'recording_sid' => $sid];
    }
}
