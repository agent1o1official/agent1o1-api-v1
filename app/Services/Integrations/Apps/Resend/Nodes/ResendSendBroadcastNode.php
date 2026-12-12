<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'resend_send_broadcast', category: 'resend')]
class ResendSendBroadcastNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Send Broadcast';
    }

    public function description(): string
    {
        return 'Sends a broadcast to its audience, now or at a set time.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['broadcast_id'],
            'properties' => [
                ...$this->credentialFields(),
                'broadcast_id' => Field::text('Broadcast id', 'The id Create Broadcast returned.'),
                'scheduled_at' => Field::advanced(Field::datetime('Send at', 'Leave empty to send now.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->pathPart($config, 'broadcast_id', 'The broadcast id');
        $at = null;

        if (filled($config['scheduled_at'] ?? null)) {
            $when = Date::parse(Cast::string($config['scheduled_at']))->utc();

            if ($when->lte(now())) {
                throw new InvalidArgumentException('"Send at" must be in the future.');
            }

            $at = $when->toIso8601String();
        }

        $this->resend($context, $config, 'POST', "/broadcasts/{$id}/send", $at === null ? [] : ['scheduled_at' => $at]);

        return ['sent' => true, 'broadcast_id' => trim(Cast::string($config['broadcast_id'])), 'scheduled_at' => $at];
    }
}
