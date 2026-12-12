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

#[AsNode(type: 'resend_reschedule_email', category: 'resend')]
class ResendRescheduleEmailNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Reschedule Email';
    }

    public function description(): string
    {
        return 'Moves the send time of a scheduled email.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email_id', 'scheduled_at'],
            'properties' => [
                ...$this->credentialFields(),
                'email_id' => Field::text('Email id'),
                'scheduled_at' => Field::datetime('New send time', 'In the future, within 30 days.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->pathPart($config, 'email_id', 'The email id');
        $at = Date::parse($this->requiredString($config, 'scheduled_at', 'The new send time'))->utc();

        if ($at->lte(now()) || $at->gt(now()->addDays(30))) {
            throw new InvalidArgumentException('The new send time must be in the future, within 30 days.');
        }

        $this->resend($context, $config, 'PATCH', "/emails/{$id}", ['scheduled_at' => $at->toIso8601String()]);

        return ['rescheduled' => true, 'id' => trim(Cast::string($config['email_id'])), 'scheduled_at' => $at->toIso8601String()];
    }
}
