<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_list_senders', category: 'postmark')]
class PostmarkListSendersNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: List Sender Signatures';
    }

    public function description(): string
    {
        return 'Lists the confirmed sender signatures. Needs the Account API token on the connection.';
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
        $found = (array) $this->postmark($context, $config, 'GET', '/senders', query: ['count' => 500, 'offset' => 0], account: true);
        $senders = array_values(array_filter((array) ($found['SenderSignatures'] ?? []), is_array(...)));

        return ['senders' => array_map(fn (array $sender): array => ['id' => $sender['ID'] ?? null, 'email' => $sender['EmailAddress'] ?? null, 'name' => $sender['Name'] ?? null, 'confirmed' => $sender['Confirmed'] ?? null, 'domain' => $sender['Domain'] ?? null], $senders), 'count' => count($senders)];
    }
}
