<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_get_account', category: 'sendgrid')]
class SendGridGetAccountNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Get Account';
    }

    public function description(): string
    {
        return 'Gets the account type and sender reputation, and checks the API key works.';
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
        $account = (array) $this->sendgrid($context, $config, 'GET', '/user/account');

        return ['type' => $account['type'] ?? null, 'reputation' => $account['reputation'] ?? null];
    }
}
