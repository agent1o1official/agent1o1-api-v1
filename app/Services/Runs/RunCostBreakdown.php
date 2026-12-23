<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Integrations\CoreCategory;
use App\Enums\Runs\NodeRunStatus;
use App\Models\Ai\AiCallEvent;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Ai\Usage\UsageLabels;
use App\Services\Integrations\Registry\NodeRegistry;

/**
 * Break a run's credits into what members recognise: steps run, AI steps, other steps, and each step,
 * with the models its AI calls used.
 *
 * A step not charged yet shows what it will cost. Steps that are never charged are left out: the skipped and cancelled
 * ones, and those a retry kept from the earlier run.
 */
final readonly class RunCostBreakdown
{
    public function __construct(
        private CreditMeter $meter,
        private NodeRegistry $registry,
        private UsageLabels $labels,
    ) {}

    /**
     * Get the breakdown.
     *
     * @return array<string, mixed>
     */
    public function for(Run $run): array
    {
        $nodeRuns = $run->nodeRuns()->with('creditTransaction')->whereIn('status', [NodeRunStatus::Completed, NodeRunStatus::Failed])->where('carried_over', false)->oldest()->get();
        $groups = ['base' => 0, 'ai' => 0, 'other' => 0];
        $steps = [];

        foreach ($nodeRuns as $nodeRun) {
            $credits = $nodeRun->creditTransaction->credits ?? $this->meter->nodeRun($nodeRun->type, $nodeRun->usage);
            $isAi = $this->registry->descriptor($nodeRun->type)?->category === CoreCategory::AiAutomation->value;
            $groups['base'] += min(1, $credits);
            $groups[$isAi ? 'ai' : 'other'] += max(0, $credits - 1);
            $steps[] = ['node_run_id' => $nodeRun->id, 'key' => $nodeRun->key, 'type' => $nodeRun->type, 'status' => $nodeRun->status->value, 'credits' => $credits, 'charged' => $nodeRun->creditTransaction !== null];
        }

        return [
            'run_id' => $run->id,
            'status' => $run->status->value,
            'in_progress' => ! $run->status->isTerminal(),
            'credits' => array_sum($groups),
            'charged_credits' => (int) $nodeRuns->sum(fn (NodeRun $nodeRun): int => $nodeRun->creditTransaction->credits ?? 0),
            'lines' => [
                ['key' => 'base', 'label' => 'Steps run', 'credits' => $groups['base']],
                ['key' => 'ai', 'label' => 'AI steps', 'credits' => $groups['ai']],
                ['key' => 'other', 'label' => 'Data, web and custom steps', 'credits' => $groups['other']],
            ],
            'steps' => $steps,
            'models' => $this->models($run),
        ];
    }

    /**
     * Sum the run's AI calls by model and where they ran, as members may see them.
     *
     * @return list<array<string, mixed>>
     */
    private function models(Run $run): array
    {
        return $this->labels->group(AiCallEvent::query()
            ->toBase()
            ->where('run_id', $run->id)
            ->selectRaw('provider, model, own_key, count(*) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens')
            ->groupBy('provider', 'model', 'own_key')
            ->get()
            ->all(), ['calls', 'input_tokens', 'output_tokens']);
    }
}
