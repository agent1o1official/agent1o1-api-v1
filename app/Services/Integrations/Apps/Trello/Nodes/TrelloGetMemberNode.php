<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_get_member', category: 'trello')]
class TrelloGetMemberNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected Trello member: their name and username. Checks the connection works.';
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
        $me = $this->trello($context, $config, 'GET', '/members/me', ['fields' => 'id,fullName,username,email']);

        return ['id' => $me['id'] ?? null, 'name' => $me['fullName'] ?? null, 'username' => $me['username'] ?? null, 'email' => $me['email'] ?? null];
    }
}
