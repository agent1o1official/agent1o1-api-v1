<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\TriggersEvents;

use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Starts a workflow on a cron schedule, or once at a set time, in the chosen timezone. */
#[AsNode(type: 'schedule_trigger', category: 'triggers-events', icon: 'calendar-03')]
final class ScheduleTriggerNode extends TriggerNode
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Schedule';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Starts the workflow on a repeating schedule, or once at a set time.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return $this->withActivateSwitch([
            'type' => 'object',
            'properties' => [
                'cron' => Field::text('Schedule (cron)', 'Five fields: minute hour day month weekday. "0 9 * * 1-5" is weekdays at 9:00.', '0 9 * * *'),
                'run_once_at' => Field::datetime('Run once at', 'Runs a single time at this date and time, then switches the trigger off. Leave the schedule empty when using this. A time with no offset is read in the timezone below.'),
                'timezone' => Field::dynamic('Timezone', 'system.timezones', 'The schedule runs in this timezone. Leave empty to use the workspace timezone.', 'Workspace timezone', allowCustom: false),
            ],
        ]);
    }

    /** Get how its runs arrive. */
    protected function source(): string
    {
        return 'schedule';
    }
}
