<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'sendgrid_get_stats', category: 'sendgrid')]
class SendGridGetStatsNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Get Email Stats';
    }

    public function description(): string
    {
        return 'Reads the email stats (delivered, opens, clicks, bounces...) for a date range, by day, week or month, with totals.';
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
                'start_date' => Field::text('From', 'A date, e.g. 2026-03-01. Empty is the last 7 days.', '2026-03-01'),
                'end_date' => Field::advanced(Field::text('To', 'A date. Empty is today.', '2026-03-31')),
                'aggregated_by' => Field::advanced(Field::select('Group by', ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'], null, 'day')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $start = filled($config['start_date'] ?? null) ? Date::parse(Cast::string($config['start_date'])) : now()->subDays(7);
        $end = filled($config['end_date'] ?? null) ? Date::parse(Cast::string($config['end_date'])) : now();

        if ($end->lt($start)) {
            throw new InvalidArgumentException('"To" is before "From".');
        }

        $days = (array) $this->sendgrid($context, $config, 'GET', '/stats', query: ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'aggregated_by' => in_array($config['aggregated_by'] ?? 'day', ['day', 'week', 'month'], true) ? ($config['aggregated_by'] ?? 'day') : 'day']);
        $totals = [];
        $periods = [];

        foreach (array_filter($days, is_array(...)) as $day) {
            $metrics = Cast::array(data_get($day, 'stats.0.metrics') ?? []);
            $periods[] = ['date' => $day['date'] ?? null, ...$metrics];

            foreach ($metrics as $name => $value) {
                $totals[$name] = ($totals[$name] ?? 0) + Cast::int($value);
            }
        }

        return ['periods' => $periods, 'totals' => (object) $totals, 'count' => count($periods)];
    }
}
