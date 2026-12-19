<?php

declare(strict_types=1);

namespace App\Contracts\Admin;

use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;

/** Look for one kind of problem, by a rule's thresholds. */
interface AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string;

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array;

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array;
}
