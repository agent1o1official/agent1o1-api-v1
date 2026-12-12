<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_new_button_click', category: 'discord')]
class DiscordNewButtonClickNode extends AbstractDiscordInteractionTriggerNode
{
    public function name(): string
    {
        return 'Discord: Button Clicked';
    }

    public function description(): string
    {
        return 'Starts a flow when someone presses a button (or picks from a menu) under a message the bot sent. Give the button a custom_id in "Send Message". Needs instant delivery (the bot\'s Interactions URL), and the connection must hold the Application ID and Public key.';
    }

    public function kind(): string
    {
        return 'button_click';
    }

    public function triggerName(): string
    {
        return 'Discord: Button clicked';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone presses a button under a message the bot sent.';
    }

    protected function filterFields(): array
    {
        return [
            'custom_id' => Field::text('Only this button', 'The button\'s custom_id. End with * to match a prefix, e.g. approve:*. Leave empty for any button.', 'approve:*'),
            'channel_id' => Field::advanced(Field::text('Only in this channel', 'A channel id.')),
        ];
    }

    protected function matches(array $item, array $config): bool
    {
        $expected = trim(Cast::string($config['custom_id'] ?? ''));
        $id = Cast::string($item['custom_id'] ?? '');
        $channel = trim(Cast::string($config['channel_id'] ?? ''));

        return ($expected === '' || (str_ends_with($expected, '*') ? str_starts_with($id, substr($expected, 0, -1)) : $id === $expected))
            && ($channel === '' || Cast::string($item['channel_id'] ?? '') === $channel);
    }
}
