<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Date;

/**
 * Turns an interaction Discord posts to the bot's Interactions URL (a slash
 * command, a button press) into the flat record a flow receives.
 */
final class DiscordInteraction
{
    public const int TYPE_PING = 1;

    public const int TYPE_COMMAND = 2;

    public const int TYPE_COMPONENT = 3;

    public const int TYPE_AUTOCOMPLETE = 4;

    public const int TYPE_MODAL = 5;

    /**
     * The interaction as a trigger item, or null for a kind no trigger is for.
     *
     * @param  array<string, mixed>  $interaction
     *
     * @return array<string, mixed>|null
     */
    public static function item(array $interaction): ?array
    {
        $type = Cast::int($interaction['type'] ?? 0);

        if (! in_array($type, [self::TYPE_COMMAND, self::TYPE_COMPONENT], true)) {
            return null;
        }

        $user = (array) (data_get($interaction, 'member.user') ?? data_get($interaction, 'user') ?? []);
        $data = (array) ($interaction['data'] ?? []);
        $id = Cast::string($interaction['id'] ?? '');

        $item = [
            'kind' => $type === self::TYPE_COMMAND ? 'slash_command' : 'button_click',
            'interaction_id' => $id,
            'interaction_token' => $interaction['token'] ?? null,
            'application_id' => $interaction['application_id'] ?? null,
            'guild_id' => $interaction['guild_id'] ?? null,
            'channel_id' => $interaction['channel_id'] ?? data_get($interaction, 'channel.id'),
            'user_id' => $user['id'] ?? null,
            'username' => $user['username'] ?? null,
            'display_name' => data_get($interaction, 'member.nick') ?? data_get($user, 'global_name') ?? data_get($user, 'username'),
            'role_ids' => Cast::strings(data_get($interaction, 'member.roles')),
            'locale' => $interaction['locale'] ?? null,
            'created_at' => is_numeric($id) ? Date::createFromTimestampMsUTC((Cast::int($id) >> 22) + 1420070400000)->toIso8601String() : null,
        ];

        if ($type === self::TYPE_COMMAND) {
            [$name, $subcommand, $options] = self::command(Cast::array($data));

            return [...$item, 'command' => $name, 'subcommand' => $subcommand, 'options' => $options, 'command_id' => $data['id'] ?? null];
        }

        return [
            ...$item,
            'custom_id' => $data['custom_id'] ?? null,
            // A select menu sends the values chosen; a button sends none.
            'values' => array_values((array) ($data['values'] ?? [])),
            'message_id' => data_get($interaction, 'message.id'),
            'message_content' => data_get($interaction, 'message.content'),
        ];
    }

    /**
     * The command's name, its subcommand and its options as a name => value map.
     *
     * @param  array<string, mixed>  $data
     *
     * @return array{0: ?string, 1: ?string, 2: array<string, mixed>}
     */
    private static function command(array $data): array
    {
        $name = isset($data['name']) ? strtolower(Cast::string($data['name'])) : null;
        $options = (array) ($data['options'] ?? []);
        $subcommand = null;

        // A subcommand (type 1) or a group of them (type 2) wraps the real options.
        while ($options !== [] && in_array(data_get($options, '0.type'), [1, 2], true)) {
            $subcommand = trim($subcommand.' '.Cast::string(data_get($options, '0.name')));
            $options = (array) (data_get($options, '0.options') ?? []);
        }

        $values = [];

        foreach ($options as $option) {
            if (is_array($option) && isset($option['name'])) {
                $values[Cast::string($option['name'])] = $option['value'] ?? null;
            }
        }

        return [$name, $subcommand, $values];
    }
}
