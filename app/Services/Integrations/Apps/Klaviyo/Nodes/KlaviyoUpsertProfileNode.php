<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_upsert_profile', category: 'klaviyo')]
class KlaviyoUpsertProfileNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Add or Update Profile';
    }

    public function description(): string
    {
        return 'Creates a profile, or updates the one with that email (or phone, or external id). Safe to run twice. Does not subscribe them to marketing: use Subscribe for that.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                ...$this->profileFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->email($config);
        $attributes = $this->profileAttributes($config);
        $result = (array) $this->klaviyo($context, $config, 'POST', '/profile-import/', ['data' => ['type' => 'profile', 'attributes' => $attributes]]);

        return $this->shapeProfile(Cast::array($result['data'] ?? []));
    }
}
