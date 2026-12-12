<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_get_member', category: 'mailgun')]
class MailgunGetMemberNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Get List Member';
    }

    public function description(): string
    {
        return 'Reads a person on a mailing list. Says whether they are on it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        $response = $this->mailgunResponse($context, $config, 'GET', '/v3/lists/'.$this->listAddress($config).'/members/'.rawurlencode($email));

        if ($response->status() === 404) {
            return ['found' => false, 'email' => $email];
        }

        $this->assertOk($response);

        return [...$this->shapeMember(Cast::array($response->json('member'))), 'found' => true];
    }
}
