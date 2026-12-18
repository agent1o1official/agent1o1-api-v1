<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\Experiment;
use App\Models\Billing\ExperimentAssignment;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Revenue\SubscriptionLedger;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;

/**
 * Super admins' side of experiments: create, start and stop them, compare variants on conversion to paying and margin per workspace, and stop one whose variant earns under its guard.
 *
 * The guard waits until a variant has 30 workspaces, so a few early
 * customers can't stop an experiment on noise.
 */
final readonly class ExperimentLab
{
    public function __construct(private SubscriptionLedger $ledger, private AdminAudit $audit) {}

    /**
     * Create one, as a draft.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function create(SuperAdmin $actor, array $data): Experiment
    {
        $variants = array_map(fn (array $variant): array => ['key' => Cast::string($variant['key'] ?? ''), 'weight' => Cast::int($variant['weight'] ?? 0), 'settings' => Cast::array($variant['settings'] ?? [])], Cast::rows($data['variants'] ?? []));

        if (count($variants) < 2 || array_sum(array_column($variants, 'weight')) <= 0) {
            throw new AdminRefused('An experiment needs at least two variants with a positive total weight.', 422);
        }

        $experiment = Experiment::query()->create([...array_intersect_key($data, array_flip(['key', 'name', 'hypothesis', 'guard_threshold'])), 'variants' => $variants, 'status' => 'draft', 'created_by' => $actor->id]);
        $this->audit->record($actor, 'intelligence.experiment.created', $experiment, null, ['key' => $experiment->key, 'variants' => array_column($variants, 'key')]);

        return $experiment;
    }

    /** Start it. */
    public function start(SuperAdmin $actor, Experiment $experiment, string $reason): Experiment
    {
        $experiment->update(['status' => 'running', 'started_at' => now(), 'stopped_at' => null, 'stopped_reason' => null]);
        $this->audit->record($actor, 'intelligence.experiment.started', $experiment, reason: $reason);

        return $experiment;
    }

    /** Stop it; workspaces go back to the defaults. */
    public function stop(?SuperAdmin $actor, Experiment $experiment, string $reason): Experiment
    {
        $experiment->update(['status' => 'stopped', 'stopped_at' => now(), 'stopped_reason' => mb_substr($reason, 0, 500)]);
        $this->audit->record($actor, 'intelligence.experiment.stopped', $experiment, reason: $reason, actorLabel: $actor instanceof SuperAdmin ? null : 'system:experiment-guard');

        return $experiment;
    }

    /**
     * Compare the variants since the experiment started.
     *
     * @return list<array{variant: string, workspaces: int, paying: int, conversion_rate: float, revenue_cents: int, ai_cost_cents: int, margin_per_workspace_cents: float}>
     */
    public function results(Experiment $experiment): array
    {
        $since = CarbonImmutable::parse($experiment->started_at ?? $experiment->created_at ?? now());
        $days = max(1, (int) $since->diffInDays(now(), true));
        $paying = [];

        foreach ($this->ledger->payingAt(CarbonImmutable::now()) as $row) {
            $paying[$row['workspace_id']] = ($paying[$row['workspace_id']] ?? 0) + $row['mrr'];
        }

        $results = [];

        foreach (ExperimentAssignment::query()->where('experiment_id', $experiment->id)->get(['workspace_id', 'variant'])->groupBy('variant') as $variant => $assignments) {
            $ids = $assignments->pluck('workspace_id')->map(fn (mixed $id): string => Cast::string($id))->all();
            $revenue = (int) round(array_sum(array_intersect_key($paying, array_flip($ids))) * $days / 30);
            $cost = (int) round((float) ModelUsageDaily::query()->whereIn('workspace_id', $ids)->where('own_key', false)->where('date', '>=', $since->toDateString())->sum('provider_cost_usd') * 100);
            $count = count($ids);
            $payingCount = count(array_intersect_key($paying, array_flip($ids)));

            $results[] = ['variant' => (string) $variant, 'workspaces' => $count, 'paying' => $payingCount, 'conversion_rate' => round($payingCount / max(1, $count), 4), 'revenue_cents' => $revenue, 'ai_cost_cents' => $cost, 'margin_per_workspace_cents' => round(($revenue - UnitEconomics::paymentFee($revenue) - $cost) / max(1, $count), 2)];
        }

        return $results;
    }

    /**
     * Stop every running experiment with a variant earning under its guard, getting their keys.
     *
     * @return list<string>
     */
    public function guard(): array
    {
        $stopped = [];

        foreach (Experiment::query()->where('status', 'running')->whereNotNull('guard_threshold')->get() as $experiment) {
            foreach ($this->results($experiment) as $result) {
                if ($result['workspaces'] >= 30 && (float) $experiment->guard_threshold > $result['margin_per_workspace_cents'] / 100) {
                    $this->stop(null, $experiment, sprintf('Variant "%s" earned $%.2f per workspace, under the $%.2f guard.', $result['variant'], $result['margin_per_workspace_cents'] / 100, $experiment->guard_threshold));
                    $stopped[] = $experiment->key;

                    break;
                }
            }
        }

        return $stopped;
    }
}
