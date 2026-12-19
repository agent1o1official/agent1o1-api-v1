<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'telegram_set_my_commands', category: 'telegram')]
class TelegramSetMyCommandsNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Set Bot Commands';
    }

    public function description(): string
    {
        return 'Sets the command menu people see when they type / to the bot.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['commands'],
            'properties' => [
                ...$this->credentialFields(),
                'commands' => Field::json('Commands', 'A list such as [{"command": "start", "description": "Say hello"}]. Up to 100.', 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $commands = array_values(array_filter($this->decoded($config['commands'] ?? null) ?? [], is_array(...)));

        if ($commands === [] || count($commands) > 100) {
            throw new InvalidArgumentException('Give between 1 and 100 commands.');
        }

        $commands = array_map(function (array $command): array {
            $name = strtolower(ltrim(trim(Cast::string($command['command'] ?? '')), '/'));
            $description = trim(Cast::string($command['description'] ?? ''));

            if (preg_match('/^[a-z0-9_]{1,32}$/', $name) !== 1 || $description === '' || mb_strlen($description) > 256) {
                throw new InvalidArgumentException("The command \"{$name}\" needs a name of 1 to 32 letters, digits or underscores and a description of up to 256 characters.");
            }

            return ['command' => $name, 'description' => $description];
        }, $commands);

        $this->call($context, $config, 'setMyCommands', ['commands' => $commands]);

        return ['set' => true, 'commands' => $commands, 'count' => count($commands)];
    }
}
