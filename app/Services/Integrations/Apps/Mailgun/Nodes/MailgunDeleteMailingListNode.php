<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_delete_mailing_list', category: 'mailgun')]
class MailgunDeleteMailingListNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Delete Mailing List';
    }

    public function description(): string
    {
        return 'Deletes a mailing list and its members. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list'],
            'properties' => [
                ...$this->credentialFields(),
                'list' => $this->listField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->mailgun($context, $config, 'DELETE', '/v3/lists/'.$this->listAddress($config));

        return ['deleted' => true, 'list' => strtolower(trim(Cast::string($config['list'])))];
    }
}
