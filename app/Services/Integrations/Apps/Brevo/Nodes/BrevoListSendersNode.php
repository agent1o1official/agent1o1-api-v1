<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_list_senders', category: 'brevo')]
class BrevoListSendersNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: List Senders';
    }

    public function description(): string
    {
        return 'Lists the verified senders emails can be sent from.';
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
        $senders = array_values(array_filter((array) (data_get((array) $this->brevo($context, $config, 'GET', '/senders'), 'senders') ?? []), is_array(...)));

        return ['senders' => array_map(fn (array $sender): array => ['id' => $sender['id'] ?? null, 'name' => $sender['name'] ?? null, 'email' => $sender['email'] ?? null, 'active' => $sender['active'] ?? null], $senders), 'count' => count($senders)];
    }
}
