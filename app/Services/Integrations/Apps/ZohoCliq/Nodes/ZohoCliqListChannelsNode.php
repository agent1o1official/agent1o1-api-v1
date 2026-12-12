<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_cliq_list_channels', category: 'zoho_cliq')]
class ZohoCliqListChannelsNode extends AbstractZohoCliqNode
{
    public function name(): string
    {
        return 'Zoho Cliq: List Channels';
    }

    public function description(): string
    {
        return 'Lists the channels you can see, and checks the connection works.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channels = (array) ($this->cliq($context, $config, 'GET', '/channels', ['limit' => $this->limit($config, 50)])['channels'] ?? []);

        return ['channels' => array_map(fn (array $channel): array => ['id' => isset($channel['channel_id']) ? Cast::string($channel['channel_id']) : null, 'name' => $channel['name'] ?? null, 'unique_name' => $channel['unique_name'] ?? null, 'description' => $channel['description'] ?? null, 'chat_id' => $channel['chat_id'] ?? null, 'members' => $channel['participant_count'] ?? null], array_values(array_filter($channels, is_array(...)))), 'count' => count($channels)];
    }
}
