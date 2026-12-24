<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Admin\SuperAdmin;
use App\Models\Ai\AiCallEvent;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\Guardrails\CostGuard;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/** The platform's spend guard rails as super admins see and change them: the kill switch, the budgets, price enforcement, and pausing one workspace's AI use. */
final readonly class SpendControls
{
    private const string THROTTLED = 'spend-controls:throttled';

    /** The settings here that are not guard rails, by the name they are changed under. */
    private const array PRICING = ['price_enforcement' => 'ai.pricing.price_enforcement', 'unpriced_fallback_mode' => 'ai.pricing.unpriced_fallback.mode'];

    public function __construct(private BillingSettings $settings, private CostGuard $guard, private AdminAudit $audit) {}

    /**
     * Show the guard rails, today's spend and the paused workspaces.
     *
     * @return array<string, mixed>
     */
    public function show(): array
    {
        $throttled = [];

        foreach (Cast::array(Cache::get(self::THROTTLED, [])) as $workspaceId => $until) {
            if (now()->lt(Cast::string($until))) {
                $throttled[] = ['workspace_id' => (string) $workspaceId, 'name' => Workspace::query()->whereKey($workspaceId)->value('name'), 'until' => Cast::string($until)];
            }
        }

        return [
            ...$this->settings->current('billing.guardrails.'),
            'price_enforcement' => config()->string('ai.pricing.price_enforcement', 'warn'),
            'unpriced_fallback_mode' => config()->string('ai.pricing.unpriced_fallback.mode', 'tier_max'),
            'today_spend_usd' => round((float) AiCallEvent::query()->where('occurred_at', '>=', today())->where('own_key', false)->sum('provider_cost_usd'), 4),
            'throttled_workspaces' => $throttled,
        ];
    }

    /**
     * Change the guard rails.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(SuperAdmin $actor, array $values, string $reason): void
    {
        $keyed = [];

        foreach ($values as $name => $value) {
            $keyed[self::PRICING[$name] ?? "billing.guardrails.{$name}"] = $value;
        }

        $before = $this->settings->set($keyed);
        $this->audit->record($actor, 'intelligence.spend_controls.updated', null, $before, $values, $reason);
    }

    /** Pause a workspace's AI use until a time. */
    public function throttle(SuperAdmin $actor, Workspace $workspace, CarbonInterface $until, string $reason): void
    {
        $this->guard->throttle($workspace, $until);
        Cache::forever(self::THROTTLED, [...Cast::array(Cache::get(self::THROTTLED, [])), $workspace->id => $until->toIso8601String()]);
        $this->audit->record($actor, 'intelligence.workspace.throttled', $workspace, null, ['until' => $until->toIso8601String()], $reason);
    }

    /** Let a paused workspace use AI again. */
    public function unthrottle(SuperAdmin $actor, Workspace $workspace, string $reason): void
    {
        $this->guard->unthrottle($workspace);
        Cache::forever(self::THROTTLED, array_diff_key(Cast::array(Cache::get(self::THROTTLED, [])), [$workspace->id => true]));
        $this->audit->record($actor, 'intelligence.workspace.unthrottled', $workspace, null, null, $reason);
    }
}
