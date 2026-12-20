<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'twilio_list_verify_services', category: 'twilio')]
class TwilioListVerifyServicesNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: List Verify Services';
    }

    public function description(): string
    {
        return 'Lists the Verify services of the account.';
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
        $services = array_values(array_filter((array) (data_get((array) $this->twilio($context, $config, 'GET', '/v2/Services', ['PageSize' => 100], 'verify'), 'services') ?? []), is_array(...)));

        return ['services' => array_map(fn (array $service): array => ['sid' => $service['sid'] ?? null, 'friendly_name' => $service['friendly_name'] ?? null, 'code_length' => $service['code_length'] ?? null], $services), 'count' => count($services)];
    }
}
