<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_create_audience', category: 'resend')]
class ResendCreateAudienceNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Create Audience';
    }

    public function description(): string
    {
        return 'Creates an audience.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Newsletter'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $audience = (array) $this->resend($context, $config, 'POST', '/audiences', ['name' => $this->requiredString($config, 'name', 'The name')]);

        return ['id' => $audience['id'] ?? null, 'name' => $audience['name'] ?? null];
    }
}
