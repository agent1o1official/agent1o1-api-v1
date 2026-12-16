<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Billing\Experiment;
use App\Models\Billing\ExperimentAssignment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Read a running experiment's setting for a workspace.
 *
 * A workspace is assigned a variant once, deterministically from its id and
 * the experiment's key, so it always sees the same one. Outside a running
 * experiment every setting is its default, so product code can always ask.
 */
final readonly class Experiments
{
    /** Get one setting of the workspace's variant, or the default outside a running experiment. */
    public function setting(string $key, string $workspaceId, string $setting, mixed $default = null): mixed
    {
        $experiment = Experiment::query()->where('key', $key)->where('status', 'running')->first();

        if (! $experiment instanceof Experiment) {
            return $default;
        }

        $variant = $this->variant($experiment, $workspaceId);

        foreach ($experiment->variants as $candidate) {
            if ($candidate['key'] === $variant) {
                return $candidate['settings'][$setting] ?? $default;
            }
        }

        return $default;
    }

    /** Get the workspace's variant, assigning it on first use. */
    public function variant(Experiment $experiment, string $workspaceId): string
    {
        $existing = ExperimentAssignment::query()->where('experiment_id', $experiment->id)->where('workspace_id', $workspaceId)->value('variant');

        if (is_string($existing)) {
            return $existing;
        }

        $variant = $this->pick($experiment, $workspaceId);

        try {
            DB::transaction(fn (): ExperimentAssignment => ExperimentAssignment::query()->create(['experiment_id' => $experiment->id, 'workspace_id' => $workspaceId, 'variant' => $variant, 'assigned_at' => now()]));
        } catch (UniqueConstraintViolationException) {
            $existing = ExperimentAssignment::query()->where('experiment_id', $experiment->id)->where('workspace_id', $workspaceId)->value('variant');

            return is_string($existing) ? $existing : $variant;
        }

        return $variant;
    }

    /** Pick a variant by weight from a hash of the workspace and experiment. */
    private function pick(Experiment $experiment, string $workspaceId): string
    {
        $total = max(1, array_sum(array_column($experiment->variants, 'weight')));
        $point = hexdec(substr(hash('sha256', "{$experiment->key}:{$workspaceId}"), 0, 8)) % $total;

        foreach ($experiment->variants as $variant) {
            $point -= $variant['weight'];

            if ($point < 0) {
                return $variant['key'];
            }
        }

        return $experiment->variants[0]['key'];
    }
}
