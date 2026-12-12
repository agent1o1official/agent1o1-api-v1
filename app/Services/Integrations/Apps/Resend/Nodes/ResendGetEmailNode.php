<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_get_email', category: 'resend')]
class ResendGetEmailNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Get Email';
    }

    public function description(): string
    {
        return 'Reads a sent email: its recipients, subject and latest status (delivered, bounced, opened...).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email_id'],
            'properties' => [
                ...$this->credentialFields(),
                'email_id' => Field::text('Email id', 'The id Send Email returned.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeEmail(Cast::array($this->resend($context, $config, 'GET', '/emails/'.$this->pathPart($config, 'email_id', 'The email id'))));
    }
}
