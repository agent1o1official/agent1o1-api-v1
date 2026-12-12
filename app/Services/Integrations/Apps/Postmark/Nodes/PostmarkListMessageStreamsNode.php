<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_list_message_streams', category: 'postmark')]
class PostmarkListMessageStreamsNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: List Message Streams';
    }

    public function description(): string
    {
        return 'Lists the server\'s message streams (transactional, broadcast, inbound).';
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
        $found = (array) $this->postmark($context, $config, 'GET', '/message-streams');
        $streams = array_map(fn (array $stream): array => ['id' => $stream['ID'] ?? null, 'name' => $stream['Name'] ?? null, 'type' => $stream['MessageStreamType'] ?? null, 'archived' => $stream['ArchivedAt'] ?? null], array_values(array_filter((array) ($found['MessageStreams'] ?? []), is_array(...))));

        return ['streams' => $streams, 'count' => count($streams)];
    }
}
