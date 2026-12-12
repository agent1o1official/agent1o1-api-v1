<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_list_campaigns', category: 'brevo')]
class BrevoListCampaignsNode extends AbstractBrevoNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Brevo: List Email Campaigns';
    }

    public function description(): string
    {
        return 'Lists email campaigns, newest first, optionally by status, with their statistics. As a trigger it starts the flow for each campaign that gets sent.';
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
                'status' => Field::select('Status', ['sent' => 'Sent', 'any' => 'Any', 'draft' => 'Draft', 'queued' => 'Scheduled', 'inProcess' => 'Sending', 'suspended' => 'Suspended', 'archive' => 'Archived'], null, 'sent'),
                'limit' => Field::integer('Max results', null, 20, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = Cast::string($config['status'] ?? 'sent');
        $campaigns = $this->listAll($context, $config, '/emailCampaigns', 'campaigns', [
            'status' => $status !== 'any' && $status !== '' ? $status : null,
            'sort' => 'desc',
            'statistics' => 'globalStats',
        ], $this->limit($config, 20), 100);

        return ['campaigns' => array_map($this->shapeCampaign(...), $campaigns), 'count' => count($campaigns)];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'campaigns';
    }

    public function triggerName(): string
    {
        return 'Brevo: Campaign sent';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a Brevo email campaign has been sent.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'status' => 'sent', 'limit' => 50];
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
