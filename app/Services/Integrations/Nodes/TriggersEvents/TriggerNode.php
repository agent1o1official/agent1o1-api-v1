<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\TriggersEvents;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\ConditionEvaluator;
use App\Services\Integrations\Nodes\Field;

/**
 * Where a workflow starts; its output is whatever started the run.
 *
 * The node doesn't fire itself: publishing turns it into a trigger the
 * scheduler, poller and webhook router act on.
 */
abstract class TriggerNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    /** Get how runs it starts arrive, when nothing else says. */
    abstract protected function source(): string;

    /** Starting a run changes nothing outside the app. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Describe what later steps can read from it.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'payload' => ['title' => 'Payload', 'description' => 'What started the run: the webhook body, the polled item, or the run input.'],
                'source' => ['title' => 'Source', 'description' => 'How the run started: manual, schedule, webhook or polling.'],
                'fired_at' => ['title' => 'Fired at', 'description' => 'When the run started (ISO 8601).'],
            ],
        ];
    }

    /** Pass on what started the run. */
    public function execute(NodeContext $context, array $config): array
    {
        return [
            'payload' => Cast::array($context->input['input'] ?? []),
            'source' => Cast::string(data_get($context->input, 'run.trigger_type')) ?: $this->source(),
            'fired_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Add the settings every trigger shares, including the hidden switch publishing uses to turn it on or off.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return array<string, mixed>
     */
    protected function withActivateSwitch(array $schema): array
    {
        [$minFailures, $maxFailures] = config()->array('triggers.max_failures_range');

        $schema['properties'] = [...Cast::array($schema['properties'] ?? []), ...[
            'if_already_running' => Field::advanced(Field::select('If the last run is still going', ['queue' => 'Start another run', 'skip' => 'Skip this event'], 'Skipping suits frequent schedules whose runs can overlap.', 'queue')),
            'max_failures' => Field::advanced(Field::integer('Switch off after failures in a row', 'Defaults to '.config()->integer('triggers.failures_before_disable').'.', null, Cast::int($minFailures), Cast::int($maxFailures))),
            'max_runs_per_minute' => Field::advanced(Field::integer('Most runs per minute', 'Extra events wait for the next minute instead of starting together. Leave empty for no limit.', null, 1, 600)),
            'batch_seconds' => Field::advanced(Field::integer('Group events for (seconds)', 'Collect events for this long, then run once with all of them as a list. Leave empty to run for each.', null, 5, 3600)),
            'debounce_seconds' => Field::advanced(Field::integer('Wait for quiet (seconds)', 'Hold events until none has arrived for this long, then run once with all of them (the newest is also in "latest"). Not together with "Group events". Checked about once a minute.', null, 5, 3600)),
            'storm_limit' => Field::advanced(Field::integer('Switch off above (events per minute)', "If more events than this arrive in a minute the trigger switches itself off and tells you, so a loop or bulk import can't start thousands of runs. Defaults to ".config()->integer('triggers.storm.max_events_per_minute').'.', null, 10, 10000)),
            'max_concurrent_runs' => Field::advanced(Field::integer('Most runs at once', 'More events wait their turn instead of starting together. Leave empty for no limit.', null, 1, 100)),
            'activate' => Field::hidden('Whether publishing switches this trigger on. Defaults to on.', 'boolean'),
        ]];

        return $schema;
    }

    /**
     * Get the "Only run when" conditions field.
     *
     * @return array<string, mixed>
     */
    protected function filtersField(): array
    {
        return Field::advanced(Field::json('Only run when', 'A list of conditions that must all match, e.g. [{"path": "action", "operator": "equals", "value": "opened"}]. Add "source": "header" to check a request header instead of the body. Operators: '.implode(', ', array_keys(ConditionEvaluator::OPERATORS)).'.', 'array'));
    }
}
