<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_list_domains', category: 'resend')]
class ResendListDomainsNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: List Domains';
    }

    public function description(): string
    {
        return 'Lists the sending domains and whether each is verified.';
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
        $found = (array) $this->resend($context, $config, 'GET', '/domains');
        $domains = array_map(fn (array $domain): array => ['id' => $domain['id'] ?? null, 'name' => $domain['name'] ?? null, 'status' => $domain['status'] ?? null, 'region' => $domain['region'] ?? null, 'created_at' => $domain['created_at'] ?? null], array_values(array_filter((array) ($found['data'] ?? []), is_array(...))));

        return ['domains' => $domains, 'count' => count($domains)];
    }
}
