<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleAnalytics\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_analytics_run_realtime_report', category: 'google_analytics')]
class GoogleAnalyticsRunRealtimeReportNode extends AbstractGoogleAnalyticsNode
{
    public function name(): string
    {
        return 'Google Analytics: Run Realtime Report';
    }

    public function description(): string
    {
        return 'Who is on your site right now: activeUsers by country, device or page, for the last 30 minutes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['property_id'],
            'properties' => [
                ...$this->credentialFields(),
                'property_id' => $this->propertyField(),
                'metrics' => Field::text('Metrics', 'Comma separated API names.', 'activeUsers'),
                'dimensions' => Field::text('Break down by', 'Comma separated API names, e.g. country, deviceCategory, unifiedScreenName.', 'country'),
                'limit' => Field::integer('Max rows', null, 50, 1, 250),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $metrics = $this->names($config['metrics'] ?? '') ?: ['activeUsers'];
        $dimensions = $this->names($config['dimensions'] ?? '');

        $report = $this->post($context, $this->propertyPath($config).':runRealtimeReport', $config, array_filter([
            'metrics' => array_map(fn (string $name): array => ['name' => $name], $metrics),
            'dimensions' => array_map(fn (string $name): array => ['name' => $name], $dimensions),
            'limit' => Cast::string($config['limit'] ?? 50),
        ]));

        return $this->rows($report);
    }
}
