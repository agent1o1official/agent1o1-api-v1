<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_commands', category: 'discord')]
class DiscordListCommandsNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Slash Commands';
    }

    public function description(): string
    {
        return 'Lists the bot\'s slash commands, everywhere or in one server.';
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
                'guild' => Field::advanced($this->guildField('Only this server\'s commands. Leave empty for the global ones.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $application = $this->applicationId($context, $config);
        $guild = $this->id($config, 'guild', 'The server', required: false);
        $commands = array_values(array_filter((array) $this->discord($context, $config, 'GET', $guild === null ? "/applications/{$application}/commands" : "/applications/{$application}/guilds/{$guild}/commands"), is_array(...)));

        return ['commands' => array_map(fn (array $command): array => ['id' => $command['id'] ?? null, 'name' => $command['name'] ?? null, 'description' => $command['description'] ?? null, 'option_count' => count((array) ($command['options'] ?? []))], $commands), 'count' => count($commands)];
    }
}
