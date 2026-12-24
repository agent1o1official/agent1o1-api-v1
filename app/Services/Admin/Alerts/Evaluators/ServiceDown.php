<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Contracts\Admin\HealthCheck;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Models\Admin\SystemHealthSnapshot;
use App\Services\Integrations\Nodes\Cast;

/** Notice a health check reporting down in the latest snapshot. */
final readonly class ServiceDown implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'service_down';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return [];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $snapshot = SystemHealthSnapshot::query()->latest()->first();

        if (! $snapshot instanceof SystemHealthSnapshot || $snapshot->created_at?->lt(now()->subMinutes(15))) {
            return [];
        }

        $signals = [];

        foreach ($snapshot->checks as $name => $check) {
            $check = Cast::array($check);

            if (($check['status'] ?? null) === HealthCheck::DOWN) {
                $signals[] = new AlertSignal("check:{$name}", "The {$name} check is down: ".Cast::string($check['message'] ?? ''), ['check' => $name]);
            }
        }

        return $signals;
    }
}
