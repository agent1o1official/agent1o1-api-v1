<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_mark_estimate', category: 'zoho_books')]
class ZohoBooksMarkEstimateNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Mark Estimate Accepted or Declined';
    }

    public function description(): string
    {
        return 'Marks an estimate as sent, accepted or declined.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['estimate_id', 'status'],
            'properties' => [
                ...$this->credentialFields(),
                'estimate_id' => Field::text('Estimate id', 'An id from a previous step (a long number).'),
                'status' => Field::select('Mark as', ['sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined'], null, 'accepted'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'estimate_id', 'The estimate');
        $status = in_array($config['status'] ?? null, ['sent', 'accepted', 'declined'], true) ? $config['status'] : 'accepted';

        $this->books($context, $config, 'POST', "/estimates/{$id}/status/{$status}");

        return ['id' => $id, 'status' => $status];
    }
}
