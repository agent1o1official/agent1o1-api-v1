<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'klaviyo_update_profile', category: 'klaviyo')]
class KlaviyoUpdateProfileNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Update Profile';
    }

    public function description(): string
    {
        return 'Changes a profile. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['profile'],
            'properties' => [
                ...$this->credentialFields(),
                'profile' => $this->profileField(),
                'email' => Field::text('New email'),
                ...$this->profileFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->profileId($context, $config);
        $attributes = $this->profileAttributes($config);

        if ($attributes === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeProfile(Cast::array(data_get((array) $this->klaviyo($context, $config, 'PATCH', "/profiles/{$id}", ['data' => ['type' => 'profile', 'id' => $id, 'attributes' => $attributes]]), 'data') ?? []));
    }
}
