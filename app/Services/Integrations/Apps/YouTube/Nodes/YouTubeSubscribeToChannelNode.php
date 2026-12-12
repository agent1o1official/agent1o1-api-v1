<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_subscribe_to_channel', category: 'google_youtube')]
class YouTubeSubscribeToChannelNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Subscribe to Channel';
    }

    public function description(): string
    {
        return 'Subscribes the connected account to a channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::text('Channel ID or @handle', null, '@YouTubeCreators'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channelId = $this->resolveChannelId($context, $config, Cast::string($config['channel']));

        $response = $this->post($context, '/subscriptions?part=snippet', $config, [
            'snippet' => ['resourceId' => ['kind' => 'youtube#channel', 'channelId' => $channelId]],
        ]);

        return $this->subscription($response) + ['channel_id' => $channelId];
    }
}
