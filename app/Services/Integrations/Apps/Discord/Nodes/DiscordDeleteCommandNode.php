<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'discord_delete_command', category: 'discord')]
class DiscordDeleteCommandNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Delete Slash Command';
    }

    public function description(): string
    {
        return 'Removes a slash command from the bot, by its name or id.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['command'],
            'properties' => [
                ...$this->credentialFields(),
                'command' => Field::text('Command', 'Its name (without the slash) or its id.', 'ticket'),
                'guild' => Field::advanced($this->guildField('The server it was added to. Leave empty for a global command.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $application = $this->applicationId($context, $config);
        $guild = $this->id($config, 'guild', 'The server', required: false);
        $base = $guild === null ? "/applications/{$application}/commands" : "/applications/{$application}/guilds/{$guild}/commands";
        $command = ltrim(trim($this->requiredString($config, 'command', 'The command')), '/');

        if (preg_match('/^\d{15,25}$/', $command) !== 1) {
            $found = collect((array) $this->discord($context, $config, 'GET', $base))->first(fn (mixed $item): bool => is_array($item) && strcasecmp(Cast::string($item['name'] ?? ''), $command) === 0);
            $command = is_array($found) ? Cast::string($found['id']) : throw new InvalidArgumentException("There is no slash command named \"{$command}\".");
        }

        $this->discord($context, $config, 'DELETE', "{$base}/{$command}");

        return ['deleted' => true, 'command_id' => $command];
    }
}
