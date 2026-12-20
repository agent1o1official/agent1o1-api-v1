<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleAnalytics\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_analytics_list_properties', category: 'google_analytics')]
class GoogleAnalyticsListPropertiesNode extends AbstractGoogleAnalyticsNode
{
    public function name(): string
    {
        return 'Google Analytics: List Properties';
    }

    public function description(): string
    {
        return 'Lists the GA4 properties the account can see.';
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

    protected function baseUrl(): string
    {
        return 'https://analyticsadmin.googleapis.com/v1beta';
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, '/accountSummaries', $config, ['pageSize' => 200]);
        $properties = [];

        foreach ((array) ($response['accountSummaries'] ?? []) as $account) {
            foreach ((array) (data_get($account, 'propertySummaries') ?? []) as $property) {
                $properties[] = [
                    'property_id' => preg_replace('#^properties/#', '', Cast::string(data_get($property, 'property') ?? '')),
                    'name' => data_get($property, 'displayName'),
                    'account' => data_get($account, 'displayName'),
                ];
            }
        }

        return ['properties' => $properties];
    }
}
