<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'klaviyo_set_flow_status', category: 'klaviyo')]
class KlaviyoSetFlowStatusNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Set Flow Status';
    }

    public function description(): string
    {
        return 'Turns a flow live, back to draft, or to manual (people are only added by hand).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['flow_id', 'status'],
            'properties' => [
                ...$this->credentialFields(),
                'flow_id' => Field::dynamic('Flow', 'klaviyo.flows', 'Pick a flow.', 'Welcome series'),
                'status' => Field::select('Status', ['live' => 'Live', 'draft' => 'Draft', 'manual' => 'Manual'], null, 'live'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resourceId($config, 'flow_id', 'The flow');
        $status = Cast::string($config['status'] ?? 'live');

        if (! in_array($status, ['live', 'draft', 'manual'], true)) {
            throw new InvalidArgumentException("\"{$status}\" is not a flow status. Use live, draft or manual.");
        }

        $this->klaviyo($context, $config, 'PATCH', "/flows/{$id}/", ['data' => ['type' => 'flow', 'id' => $id, 'attributes' => ['status' => $status]]]);

        return ['flow_id' => $id, 'status' => $status];
    }
}
