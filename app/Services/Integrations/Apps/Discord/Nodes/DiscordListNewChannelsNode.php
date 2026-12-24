<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Registry\AsNode;

/**
 * "New channel". Reads the server's channels every five minutes and starts a
 * flow for each one it hasn't seen.
 */
#[AsNode(type: 'discord_list_new_channels', category: 'discord')]
class DiscordListNewChannelsNode extends DiscordListChannelsNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Discord: List New Channels';
    }

    public function description(): string
    {
        return 'Lists the channels of a server, oldest first. As a trigger it starts the flow for each new channel or category.';
    }

    /**
     * Oldest first, so a burst of channels runs in the order they were made.
     */
    public function execute(NodeContext $context, array $config): array
    {
        $output = parent::execute($context, $config);
        $channels = Cast::rows($output['channels'] ?? []);
        usort($channels, fn (array $a, array $b): int => Cast::int($a['id']) <=> Cast::int($b['id']));
        $output['channels'] = $channels;

        return $output;
    }

    protected function triggerItemsPath(): ?string
    {
        return 'channels';
    }

    public function triggerName(): string
    {
        return 'Discord: New channel';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a channel or category is created in a Discord server. Checks every five minutes.';
    }
}
