<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_add_profile_to_list', category: 'klaviyo')]
class KlaviyoAddProfileToListNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Add Profile to List';
    }

    public function description(): string
    {
        return 'Puts a profile on a list without changing their consent. To collect consent, use Subscribe.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'profile'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->listField(),
                'profile' => $this->profileField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->resourceId($config, 'list_id', 'The list');
        $profile = $this->profileId($context, $config);

        $this->klaviyo($context, $config, 'POST', "/lists/{$list}/relationships/profiles/", ['data' => $this->profileRefs($profile)]);

        return ['added' => true, 'list_id' => $list, 'profile_id' => $profile];
    }
}
