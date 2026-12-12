<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_remove_member', category: 'mailgun')]
class MailgunRemoveMemberNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Remove List Member';
    }

    public function description(): string
    {
        return 'Takes a person off a mailing list.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list' => $this->listField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $email = $this->email($config);
        $response = $this->mailgunResponse($context, $config, 'DELETE', '/v3/lists/'.$this->listAddress($config).'/members/'.rawurlencode($email));

        if ($response->status() === 404) {
            return ['removed' => false, 'found' => false, 'email' => $email];
        }

        $this->assertOk($response);

        return ['removed' => true, 'found' => true, 'email' => $email];
    }
}
