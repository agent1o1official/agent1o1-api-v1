<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_get_me', category: 'monday')]
class MondayGetMeNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected monday.com user and account. Checks the connection works.';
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
        $me = (array) ($this->monday($context, $config, '{ me { id name email account { id name } } }')['me'] ?? []);

        return ['id' => isset($me['id']) ? Cast::string($me['id']) : null, 'name' => $me['name'] ?? null, 'email' => $me['email'] ?? null, 'account' => data_get($me, 'account.name')];
    }
}
