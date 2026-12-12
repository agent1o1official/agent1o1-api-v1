<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCampaigns\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_campaigns_list_subscribers', category: 'zoho_campaigns')]
class ZohoCampaignsListSubscribersNode extends AbstractZohoCampaignsNode
{
    public function name(): string
    {
        return 'Zoho Campaigns: List Subscribers';
    }

    public function description(): string
    {
        return 'Lists the people on a mailing list, newest first, by status.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_key'],
            'properties' => [
                ...$this->credentialFields(),
                'list_key' => $this->listField(),
                'status' => Field::advanced(Field::select('Status', ['active' => 'Subscribed', 'unsub' => 'Unsubscribed', 'bounce' => 'Bounced', 'spam' => 'Marked as spam'], null, 'active')),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->key($config, 'list_key', 'The mailing list');
        $subscribers = $this->listAll($context, $config, 'getlistsubscribers', 'list_of_details', ['listkey' => $list, 'status' => in_array($config['status'] ?? null, ['active', 'unsub', 'bounce', 'spam'], true) ? $config['status'] : 'active', 'sort' => 'desc'], $this->limit($config, 50));

        return ['subscribers' => array_map(fn (array $subscriber): array => $this->shapeSubscriber($subscriber, $list), $subscribers), 'count' => count($subscribers)];
    }
}
