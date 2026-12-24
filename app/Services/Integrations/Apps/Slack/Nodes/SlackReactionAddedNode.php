<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/**
 * Reactions people have added to recent messages in a channel. As a flow
 * trigger it starts a run for each new reaction, instantly through Slack's
 * Events API and otherwise by checking on a timer.
 *
 * One item per message, emoji and person, so push and poll name the same
 * reaction the same way (`ts:emoji:user`).
 */
#[AsNode(type: 'slack_reaction_added', category: 'slack')]
class SlackReactionAddedNode extends AbstractSlackNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Slack: Reactions';
    }

    public function description(): string
    {
        return 'Lists the reactions people added to recent messages in a Slack channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'The channel to watch. Pick one, or enter a channel ID.', 'C0123456789'),
                'emoji' => Field::list('Emoji', 'Only these reactions, by name without colons (white_check_mark, eyes). Leave empty for any reaction.', 'white_check_mark'),
                'limit' => Field::integer('Messages to look at', 'How many recent messages to check for reactions.', 100, 1, 1000),
            ],
        ];
    }

    /**
     * One entry per reaction a person added to a recent message.
     */
    public function execute(NodeContext $context, array $config): array
    {
        $history = $this->get($context, 'conversations.history', $config, array_filter([
            'channel' => $config['channel'],
            'limit' => $config['limit'] ?? null,
        ], fn (mixed $value): bool => $value !== null));

        $reactions = [];

        foreach ((array) ($history['messages'] ?? []) as $message) {
            foreach ((array) (data_get($message, 'reactions') ?? []) as $reaction) {
                foreach ((array) (data_get($reaction, 'users') ?? []) as $user) {
                    $reactions[] = array_filter([
                        'ts' => data_get($message, 'ts'),
                        'channel' => $config['channel'],
                        'emoji' => data_get($reaction, 'name'),
                        'user' => $user,
                        'text' => data_get($message, 'text'),
                        'thread_ts' => data_get($message, 'thread_ts'),
                    ], fn (mixed $value): bool => $value !== null);
                }
            }
        }

        return ['reactions' => $reactions];
    }

    /**
     * The reactions, narrowed to the chosen emoji when there are any.
     */
    public function triggerItems(array $output, array $config): array
    {
        $wanted = array_values(array_filter(array_map(
            fn (mixed $name): string => trim(Cast::string($name), ": \t\n\r"),
            (array) ($config['emoji'] ?? []),
        )));

        return Cast::rows(array_filter(
            (array) ($output['reactions'] ?? []),
            fn (mixed $item): bool => is_array($item)
                && filled($item['emoji'] ?? null)
                && ($wanted === [] || in_array($item['emoji'], $wanted, true)),
        ));
    }

    protected function triggerItemsPath(): ?string
    {
        return 'reactions';
    }

    public function triggerName(): string
    {
        return 'Slack: Reaction added';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone reacts to a message in the channel.';
    }

    public function triggerPollMinutes(): int
    {
        return 1;
    }

    /**
     * Wider than the node's default so a burst is not cut off.
     */
    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'limit' => max(Cast::int($config['limit'] ?? 0), 200)];
    }

    /**
     * Messages come newest first.
     */
    public function triggerListsNewestFirst(): bool
    {
        return true;
    }

    /**
     * Message, emoji and person: the same name push gives the reaction.
     */
    public function triggerItemId(array $item): string
    {
        return Cast::string($item['ts'] ?? '').':'.Cast::string($item['emoji'] ?? '').':'.Cast::string($item['user'] ?? '');
    }
}
