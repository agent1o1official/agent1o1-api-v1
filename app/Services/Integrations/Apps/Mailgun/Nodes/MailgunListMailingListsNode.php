<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_list_mailing_lists', category: 'mailgun')]
class MailgunListMailingListsNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: List Mailing Lists';
    }

    public function description(): string
    {
        return 'Lists the mailing lists with their sizes.';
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
                'limit' => Field::integer('Max results', null, 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $lists = $this->listAll($context, $config, '/v3/lists/pages', [], $this->limit($config, 100), 100);

        return ['lists' => array_map(fn (array $list): array => ['address' => $list['address'] ?? null, 'name' => $list['name'] ?? null, 'description' => $list['description'] ?? null, 'members' => $list['members_count'] ?? null, 'access_level' => $list['access_level'] ?? null, 'created_at' => $list['created_at'] ?? null], $lists), 'count' => count($lists)];
    }
}
