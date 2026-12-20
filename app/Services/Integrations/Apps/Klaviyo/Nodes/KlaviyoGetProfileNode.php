<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_get_profile', category: 'klaviyo')]
class KlaviyoGetProfileNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Get Profile';
    }

    public function description(): string
    {
        return 'Gets a profile by email or id, with their properties and marketing consent.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['profile'],
            'properties' => [
                ...$this->credentialFields(),
                'profile' => $this->profileField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->profileId($context, $config);

        return $this->shapeProfile(Cast::array(data_get((array) $this->klaviyo($context, $config, 'GET', "/profiles/{$id}", query: ['additional-fields[profile]' => 'subscriptions']), 'data') ?? []));
    }
}
