<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_get_profile', category: 'outlook')]
class OutlookGetProfileNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Get Profile';
    }

    public function description(): string
    {
        return 'Reads the connected account: its name and email address.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $me = $this->get($context, '/me', $config, ['$select' => 'id,displayName,mail,userPrincipalName']);

        return ['id' => $me['id'] ?? null, 'name' => $me['displayName'] ?? null, 'email' => $me['mail'] ?? $me['userPrincipalName'] ?? null, 'user_principal_name' => $me['userPrincipalName'] ?? null];
    }
}
