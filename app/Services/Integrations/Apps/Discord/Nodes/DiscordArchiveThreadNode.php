<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_archive_thread', category: 'discord')]
class DiscordArchiveThreadNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Archive or Lock Thread';
    }

    public function description(): string
    {
        return 'Archives or reopens a thread, and locks or unlocks it so only moderators can write.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField('Thread', 'The thread\'s id, or pick it.'),
                'archive' => Field::select('Archive', ['unchanged' => 'Leave as it is', 'archive' => 'Archive', 'reopen' => 'Reopen'], null, 'archive'),
                'lock' => Field::select('Lock', ['unchanged' => 'Leave as it is', 'lock' => 'Lock', 'unlock' => 'Unlock'], null, 'unchanged'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $thread = $this->id($config, 'channel_id', 'The thread');
        $archive = Cast::string($config['archive'] ?? 'archive');
        $lock = Cast::string($config['lock'] ?? 'unchanged');

        $updated = (array) $this->discord($context, $config, 'PATCH', "/channels/{$thread}", [
            'archived' => $archive === 'archive' ? true : ($archive === 'reopen' ? false : null),
            'locked' => $lock === 'lock' ? true : ($lock === 'unlock' ? false : null),
        ]);

        return $this->shapeChannel(Cast::array($updated));
    }
}
