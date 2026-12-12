<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Integrations\CoreCategory;
use App\Models\Ai\AiCallEvent;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Services\Ai\Providers\AiProviderSettings;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use stdClass;

/**
 * Break a run's credits into what members recognise: steps run, AI steps, other steps, and each step,
 * with the models its AI calls used.
 *
 * A step not charged yet shows what it will cost.
 */
final readonly class RunCostBreakdown
{
    public function __construct(
        private CreditMeter $meter,
        private NodeRegistry $registry,
        private AiProviderSettings $providers,
    ) {}

    /**
     * Get the breakdown.
     *
     * @return array<string, mixed>
     */
    public function for(Run $run): array
    {
        $nodeRuns = $run->nodeRuns()->with('creditTransaction')->whereNotNull('finished_at')->oldest()->get();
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
     * Sum the run's AI calls by model and key.
     *
     * @return list<array{provider: string, provider_label: string, model: string, own_key: bool, calls: int, input_tokens: int, output_tokens: int}>
     */
    private function models(Run $run): array
    {
        return array_values(AiCallEvent::query()
            ->toBase()
            ->where('run_id', $run->id)
            ->selectRaw('provider, model, own_key, count(*) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens')
            ->groupBy('provider', 'model', 'own_key')
            ->get()
            ->map(fn (stdClass $row): array => [
                'provider' => Cast::string($row->provider),
                'provider_label' => $this->providers->label(Cast::string($row->provider)),
                'model' => Cast::string($row->model),
                'own_key' => (bool) $row->own_key,
                'calls' => is_numeric($row->calls) ? (int) $row->calls : 0,
                'input_tokens' => is_numeric($row->input_tokens) ? (int) $row->input_tokens : 0,
                'output_tokens' => is_numeric($row->output_tokens) ? (int) $row->output_tokens : 0,
            ])
            ->all());
    }
}
