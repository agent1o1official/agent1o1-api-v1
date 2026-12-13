<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Services\Admin\System\QueueInspector;
use App\Services\Integrations\Nodes\Cast;

/** Notice a queue piling up. */
final readonly class QueueBacklog implements AlertEvaluator
{
    public function __construct(private QueueInspector $queues) {}

    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'queue_backlog';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['max_size' => 1000];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $signals = [];

        foreach ($this->queues->queues() as $queue) {
            if ($queue['size'] >= Cast::int($rule->setting('max_size', 1000))) {
                $signals[] = new AlertSignal("{$queue['connection']}:{$queue['name']}", "{$queue['size']} jobs are waiting on the {$queue['name']} queue.", $queue);
            }
        }

        return $signals;
    }
}
