<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_check_send_readiness', category: 'mailchimp')]
class MailchimpCheckSendReadinessNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Check Campaign Is Ready';
    }

    public function description(): string
    {
        return 'Runs Mailchimp\'s send checklist on a draft: is it ready to send, and if not, what is missing.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_id'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_id' => $this->campaignField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->campaignId($config);
        $checklist = (array) $this->mailchimp($context, $config, 'GET', "/campaigns/{$id}/send-checklist");
        $problems = array_values(array_map(fn (array $item): string => trim(Cast::string($item['heading'] ?? '').': '.Cast::string($item['details'] ?? ''), ': '), array_filter((array) ($checklist['items'] ?? []), fn (mixed $item): bool => is_array($item) && ($item['type'] ?? null) === 'error')));

        return ['campaign_id' => $id, 'ready' => (bool) ($checklist['is_ready'] ?? false), 'problems' => $problems];
    }
}
