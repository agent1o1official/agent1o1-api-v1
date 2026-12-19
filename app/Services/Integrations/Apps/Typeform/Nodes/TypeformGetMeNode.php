<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_get_me', category: 'typeform')]
class TypeformGetMeNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Get Account';
    }

    public function description(): string
    {
        return 'Gets the account the token belongs to: its email, alias and language.';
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
        $me = (array) $this->typeform($context, $config, 'GET', '/me');

        return ['user_id' => $me['user_id'] ?? null, 'email' => $me['email'] ?? null, 'alias' => $me['alias'] ?? null, 'language' => $me['language'] ?? null];
    }
}
