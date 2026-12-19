<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_get_account', category: 'mailchimp')]
class MailchimpGetAccountNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Get Account';
    }

    public function description(): string
    {
        return 'Gets the account\'s name, plan and totals.';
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
        $account = (array) $this->mailchimp($context, $config, 'GET', '/', query: ['fields' => 'account_name,email,role,pro_enabled,total_subscribers,first_name,last_name,login_id']);

        return ['account_name' => $account['account_name'] ?? null, 'email' => $account['email'] ?? null, 'role' => $account['role'] ?? null, 'plan_is_pro' => $account['pro_enabled'] ?? null, 'total_subscribers' => $account['total_subscribers'] ?? null];
    }
}
