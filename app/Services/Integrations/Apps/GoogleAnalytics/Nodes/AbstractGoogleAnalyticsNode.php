<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleAnalytics\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsGoogleJsonApi;
use App\Services\Integrations\Nodes\Field;
use InvalidArgumentException;

/**
 * Shared request handling and report shaping for the Google Analytics (GA4)
 * node family.
 */
abstract class AbstractGoogleAnalyticsNode implements DeclaresEffect, Node
{
    use CallsGoogleJsonApi;

    protected function baseUrl(): string
    {
        return 'https://analyticsdata.googleapis.com/v1beta';
    }

    protected function appName(): string
    {
        return 'Google Analytics';
    }

    /**
     * @return array<string, mixed>
     */
    protected function propertyField(): array
    {
        return Field::dynamic('Property', 'google_analytics.properties', 'Pick a GA4 property, or enter its numeric ID.', '123456789');
    }

    /**
     * `/properties/{id}` with the numeric ID checked, so the value can only
     * ever name a property.
     *
     * @param  array<string, mixed>  $config
     */
    protected function propertyPath(array $config): string
    {
        $id = trim(Cast::string(preg_replace('#^properties/#', '', trim(Cast::string($config['property_id'])))));

        if (preg_match('/^\d+$/', $id) !== 1) {
            throw new InvalidArgumentException('Google Analytics: the property ID is a number, such as 123456789.');
        }

        return "/properties/{$id}";
    }

    /**
     * Names from a comma separated string or a list.
     *
     * @return list<string>
     */
    protected function names(mixed $value): array
    {
        $parts = is_array($value) ? $value : preg_split('/[\s,]+/', Cast::string($value), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(array_map(fn (mixed $name): string => trim(Cast::string($name)), (array) $parts))));
    }

    /**
     * A report as rows keyed by dimension and metric name. Metric values are
     * numbers; dimension values stay text.
     *
     * @param  array<string, mixed>  $report
     *
     * @return array<string, mixed>
     */
    protected function rows(array $report): array
    {
        $dimensions = array_map(fn (array $header): string => Cast::string($header['name'] ?? ''), Cast::rows($report['dimensionHeaders'] ?? []));
        $metrics = array_map(fn (array $header): string => Cast::string($header['name'] ?? ''), Cast::rows($report['metricHeaders'] ?? []));

        $rows = array_map(function (array $row) use ($dimensions, $metrics): array {
            $result = [];

            foreach ($dimensions as $index => $name) {
                $result[$name] = data_get($row, ['dimensionValues', $index, 'value']);
            }

            foreach ($metrics as $index => $name) {
                $value = data_get($row, ['metricValues', $index, 'value']);
                $result[$name] = is_numeric($value) ? $value + 0 : $value;
            }

            return $result;
        }, Cast::rows($report['rows'] ?? []));

        return ['rows' => $rows, 'row_count' => Cast::int($report['rowCount'] ?? count($rows))];
    }
}
