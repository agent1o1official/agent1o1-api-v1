<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_remove_profile_from_list', category: 'klaviyo')]
class KlaviyoRemoveProfileFromListNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Remove Profile from List';
    }

    public function description(): string
    {
        return 'Takes a profile off a list.';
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

        $this->klaviyo($context, $config, 'DELETE', "/lists/{$list}/relationships/profiles/", ['data' => $this->profileRefs($profile)]);

        return ['removed' => true, 'list_id' => $list, 'profile_id' => $profile];
    }
}
