<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_list_lists', category: 'sendgrid')]
class SendGridListListsNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: List Lists';
    }

    public function description(): string
    {
        return 'Lists the marketing lists with their sizes.';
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
        $found = (array) $this->sendgrid($context, $config, 'GET', '/marketing/lists', query: ['page_size' => $this->limit($config, 100, 1000)]);
        $lists = array_map(fn (array $list): array => ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null, 'contacts' => $list['contact_count'] ?? null], array_values(array_filter((array) ($found['result'] ?? []), is_array(...))));

        return ['lists' => $lists, 'count' => count($lists)];
    }
}
