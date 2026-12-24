<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Enums\Runs\NodeRunStatus;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Services\Integrations\Nodes\Cast;

/**
 * Combine what reached a Join Paths step, so the step after it can use the branches together.
 *
 * Each branch either arrived with its output, was never taken, or failed and
 * the run carried on. The merged result is capped; branches past the cap are
 * named, their outputs left on their own steps.
 *
 * @phpstan-import-type Graph from Workflow
 */
final class JoinResults
{
    public const string NONE = 'none';

    public const string BY_STEP = 'by_step';

    public const string LIST = 'list';

    public const int MAX_BYTES = 1_000_000;

    /**
     * Get how the join combines: by step name unless set, as its settings say.
     *
     * @param  array<string, mixed>  $config
     */
    public static function mode(array $config): string
    {
        $mode = Cast::string($config['combine'] ?? self::BY_STEP);

        return in_array($mode, [self::NONE, self::BY_STEP, self::LIST], true) ? $mode : self::BY_STEP;
    }

    /**
     * Combine the branches feeding the join.
     *
     * @param  Graph  $graph
     *
     * @return array<string, mixed>
     */
    public function combine(Run $run, string $key, array $graph, string $mode): array
    {
        if ($mode === self::NONE) {
            return [];
        }

        $edges = [];

        foreach ($graph['edges'] as $edge) {
            if ($edge['to'] === $key && $edge['condition'] !== WorkflowEdge::ERROR_CONDITION) {
                $edges[$edge['from']][] = $edge;
            }
        }

        $sources = array_map(fn (): bool => true, $edges);
        $nodeRuns = $run->nodeRuns()->whereIn('key', array_keys($sources))->get()->keyBy('key');
        $results = [];
        $arrived = [];
        $skipped = [];
        $failed = [];
        $omitted = [];
        $bytes = 0;

        foreach (array_keys($sources) as $source) {
            $nodeRun = $nodeRuns->get($source);

            if ($nodeRun === null || $nodeRun->status === NodeRunStatus::Skipped) {
                $skipped[] = $source;

                continue;
            }

            if ($nodeRun->status === NodeRunStatus::Completed && ! array_any($edges[$source], fn (array $edge): bool => RunGraph::edgeTaken($edge, $nodeRun, $graph))) {
                $skipped[] = $source;

                continue;
            }

            if ($nodeRun->status === NodeRunStatus::Failed) {
                $failed[] = $source;

                continue;
            }

            $arrived[] = $source;
            $size = strlen((string) json_encode($nodeRun->output ?? []));

            if ($bytes + $size > self::MAX_BYTES) {
                $omitted[] = $source;

                continue;
            }

            $bytes += $size;
            $results[$source] = $nodeRun->output ?? [];
        }

        return [
            'results' => $mode === self::LIST ? array_values($results) : $results,
            'count' => count($arrived),
            'arrived' => $arrived,
            'skipped' => $skipped,
            'failed' => $failed,
            'omitted' => $omitted,
        ];
    }
}
