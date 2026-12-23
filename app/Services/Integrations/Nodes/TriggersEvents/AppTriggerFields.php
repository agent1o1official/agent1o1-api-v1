<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\TriggersEvents;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;

/**
 * The trigger settings an app reader gets on top of its own, read by publishing when the step starts the workflow.
 */
final class AppTriggerFields
{
    /**
     * Add the trigger settings to a reader's own.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return array<string, mixed>
     */
    public static function addTo(array $schema, int $defaultPollMinutes): array
    {
        [$minFailures, $maxFailures] = config()->array('triggers.max_failures_range');

        $schema['properties'] = [...Cast::array($schema['properties'] ?? []), ...[
            'activate' => Field::hidden('Activate as flow trigger: publishing then starts a run for each new item.', 'boolean'),
            'poll_interval_minutes' => Field::advanced(Field::integer('Trigger: check every (minutes)', 'Only used when this step is activated as a flow trigger.', $defaultPollMinutes, max(1, config()->integer('triggers.min_poll_interval_minutes')), 1440)),
            'if_already_running' => Field::advanced(Field::select('Trigger: if the last run is still going', ['queue' => 'Start another run', 'skip' => 'Skip this item'], null, 'queue')),
            'max_failures' => Field::advanced(Field::integer('Trigger: switch off after failures in a row', 'Defaults to '.config()->integer('triggers.failures_before_disable').'.', null, Cast::int($minFailures), Cast::int($maxFailures))),
            'start_from' => Field::advanced(Field::select('Trigger: start from', ['now' => 'Only items that arrive from now on', 'beginning' => 'Also the items already there'], 'Decides what the first check does with what is already in the app.', 'now')),
            'max_runs_per_minute' => Field::advanced(Field::integer('Trigger: most runs per minute', 'Extra items wait for the next minute instead of starting together. Leave empty for no limit.', null, 1, 600)),
            'batch_seconds' => Field::advanced(Field::integer('Trigger: group events for (seconds)', 'Collect events for this long, then run once with all of them as a list. Leave empty to run for each.', null, 5, 3600)),
            'debounce_seconds' => Field::advanced(Field::integer('Trigger: wait for quiet (seconds)', 'Hold events until none has arrived for this long, then run once with all of them (the newest is also in "latest"). Not together with "group events". Checked about once a minute.', null, 5, 3600)),
            'storm_limit' => Field::advanced(Field::integer('Trigger: switch off above (events per minute)', 'If more events than this arrive in a minute the trigger switches itself off and tells you. Defaults to '.config()->integer('triggers.storm.max_events_per_minute').'. Not applied when events are grouped or waiting for quiet.', null, 10, 10000)),
            'max_concurrent_runs' => Field::advanced(Field::integer('Trigger: most runs at once', 'More items wait their turn instead of starting together. Leave empty for no limit.', null, 1, 100)),
        ]];

        return $schema;
    }
}
