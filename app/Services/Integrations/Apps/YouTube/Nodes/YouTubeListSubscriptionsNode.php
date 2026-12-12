<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_list_subscriptions', category: 'google_youtube')]
class YouTubeListSubscriptionsNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: List Subscriptions';
    }

    public function description(): string
    {
        return 'Lists the channels the connected account is subscribed to.';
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
                'max_results' => Field::integer('Max results', null, 25, 1, 50),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, '/subscriptions', $config, [
            'part' => 'snippet',
            'mine' => 'true',
            'order' => 'alphabetical',
            'maxResults' => $config['max_results'] ?? 25,
        ]);

        return ['subscriptions' => array_map(fn (array $item): array => $this->subscription(Cast::array($item)), Cast::rows($response['items'] ?? []))];
    }
}
