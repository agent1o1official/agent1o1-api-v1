<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_list_members', category: 'mailgun')]
class MailgunListMembersNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: List Members';
    }

    public function description(): string
    {
        return 'Lists the people on a mailing list, optionally only subscribed or unsubscribed.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list'],
            'properties' => [
                ...$this->credentialFields(),
                'list' => $this->listField(),
                'subscribed' => Field::advanced(Field::select('Show', ['any' => 'Everyone', 'yes' => 'Subscribed', 'no' => 'Unsubscribed'], null, 'any')),
                'limit' => Field::integer('Max results', null, 100, 1, 10000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $filter = Cast::string($config['subscribed'] ?? 'any');
        $members = $this->listAll($context, $config, '/v3/lists/'.$this->listAddress($config).'/members/pages', ['subscribed' => in_array($filter, ['yes', 'no'], true) ? $filter : null], $this->limit($config, 100, 10000), 100);

        return ['members' => array_map($this->shapeMember(...), $members), 'count' => count($members)];
    }
}
