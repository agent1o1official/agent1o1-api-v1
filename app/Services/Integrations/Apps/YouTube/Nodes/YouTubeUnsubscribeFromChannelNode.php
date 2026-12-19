<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'google_youtube_unsubscribe_from_channel', category: 'google_youtube')]
class YouTubeUnsubscribeFromChannelNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Unsubscribe from Channel';
    }

    public function description(): string
    {
        return 'Unsubscribes the connected account from a channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $subscription = data_get($this->get($context, '/subscriptions', $config, ['part' => 'id', 'mine' => 'true', 'forChannelId' => $channelId]), 'items.0');

        if (! is_array($subscription)) {
            throw new RuntimeException("YouTube: the connected account is not subscribed to the channel \"{$channelId}\".");
        }

        $this->delete($context, '/subscriptions?'.http_build_query(['id' => $subscription['id']]), $config);

        return ['unsubscribed' => true, 'channel_id' => $channelId];
    }
}
