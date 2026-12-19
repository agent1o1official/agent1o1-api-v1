<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Admin\SuperAdminAuthEvent;
use App\Models\Admin\AlertRule;
use App\Models\Admin\SuperAdminLoginEvent;
use App\Services\Integrations\Nodes\Cast;

/** Notice repeated failed super admin sign-ins. */
final readonly class AdminSecurity implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'admin_security';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['window_minutes' => 15, 'min_failures' => 10];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $failures = SuperAdminLoginEvent::query()->whereIn('event', [SuperAdminAuthEvent::LoginFailed->value, SuperAdminAuthEvent::TwoFactorFailed->value])
            ->where('created_at', '>=', now()->subMinutes(Cast::int($rule->setting('window_minutes', 15))))->count();

        return $failures < Cast::int($rule->setting('min_failures', 10)) ? [] : [new AlertSignal('sign_in_failures', "{$failures} super admin sign-ins failed in the last ".Cast::int($rule->setting('window_minutes', 15)).' minutes.', ['failures' => $failures])];
    }
}
