<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_list_audiences', category: 'resend')]
class ResendListAudiencesNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: List Audiences';
    }

    public function description(): string
    {
        return 'Lists the audiences (groups of contacts).';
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
        $found = (array) $this->resend($context, $config, 'GET', '/audiences');
        $audiences = array_map(fn (array $audience): array => ['id' => $audience['id'] ?? null, 'name' => $audience['name'] ?? null, 'created_at' => $audience['created_at'] ?? null], array_values(array_filter((array) ($found['data'] ?? []), is_array(...))));

        return ['audiences' => $audiences, 'count' => count($audiences)];
    }
}
