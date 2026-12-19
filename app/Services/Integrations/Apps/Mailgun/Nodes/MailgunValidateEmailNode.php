<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_validate_email', category: 'mailgun')]
class MailgunValidateEmailNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Validate Email';
    }

    public function description(): string
    {
        return 'Checks whether an address can receive mail: deliverable, risky or not. Needs Mailgun\'s validation service on the plan.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $result = (array) $this->mailgun($context, $config, 'GET', '/v4/address/validate', query: ['address' => $this->email($config)]);

        return ['email' => $result['address'] ?? $this->email($config), 'result' => $result['result'] ?? null, 'risk' => $result['risk'] ?? null, 'reason' => array_values((array) ($result['reason'] ?? [])), 'disposable' => (bool) ($result['is_disposable_address'] ?? false), 'role' => (bool) ($result['is_role_address'] ?? false), 'did_you_mean' => $result['did_you_mean'] ?? null];
    }
}
