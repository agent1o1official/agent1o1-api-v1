<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_get_server', category: 'postmark')]
class PostmarkGetServerNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Server';
    }

    public function description(): string
    {
        return 'Reads the server the token belongs to: its name, inbound address and tracking settings. Checks the token works.';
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
        $server = (array) $this->postmark($context, $config, 'GET', '/server');

        return ['id' => $server['ID'] ?? null, 'name' => $server['Name'] ?? null, 'inbound_address' => $server['InboundAddress'] ?? null, 'inbound_hook_url' => $server['InboundHookUrl'] ?? null, 'track_opens' => $server['TrackOpens'] ?? null, 'track_links' => $server['TrackLinks'] ?? null, 'delivery_type' => $server['DeliveryType'] ?? null];
    }
}
