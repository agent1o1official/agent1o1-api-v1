<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_delete_invite', category: 'discord')]
class DiscordDeleteInviteNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Delete Invite';
    }

    public function description(): string
    {
        return 'Revokes an invite link.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['code'],
            'properties' => [
                ...$this->credentialFields(),
                'code' => Field::text('Invite code', 'The part after discord.gg/.', 'abc123'),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $code = basename(trim($this->requiredString($config, 'code', 'The invite code')));

        $this->discord($context, $config, 'DELETE', '/invites/'.rawurlencode($code), reason: $config['reason'] ?? null);

        return ['deleted' => true, 'code' => $code];
    }
}
