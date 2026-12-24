<?php

declare(strict_types=1);

namespace App\Contracts\Admin;

use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;

/** An alert rule that also does something about what it finds; trying it out must only look. */
interface ActsOnFindings
{
    /**
     * Look without doing anything.
     *
     * @return list<AlertSignal>
     */
    public function preview(AlertRule $rule): array;
}
