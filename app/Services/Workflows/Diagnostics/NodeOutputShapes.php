<?php

declare(strict_types=1);

namespace App\Services\Workflows\Diagnostics;

use App\Enums\Runs\NodeRunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Know what a step type's output looks like in one workspace, from pinned data first and then recent successful runs.
 *
 * The same type can return differently shaped data per account, so shapes are never shared across workspaces.
 */
final class NodeOutputShapes
{
    private const int RECENT_RUNS = 200;

    private const int SAMPLES = 5;

    /** @var array<string, ?array<string, mixed>> */
    private array $cache = [];

    public function __construct(private readonly OutputSchemaInferrer $inferrer) {}

    /**
     * Get the shape, or null when the workspace has never seen the type produce output.
     *
     * @return ?array<string, mixed>
     */
    public function schemaFor(Workspace $workspace, string $type): ?array
    {
        $key = "{$workspace->id}:{$type}";

        if (! array_key_exists($key, $this->cache)) {
            $samples = $this->samples($workspace, $type);
            $this->cache[$key] = $samples === [] ? null : $this->inferrer->infer($samples);
        }

        return $this->cache[$key];
    }

    /**
     * Get a stand-in output of the shape.
     *
     * @return ?array<string, mixed>
     */
    public function placeholderFor(Workspace $workspace, string $type): ?array
    {
        $schema = $this->schemaFor($workspace, $type);

        return $schema === null ? null : $this->inferrer->placeholder($schema);
    }

    /**
     * Get up to a few outputs: pinned ones, then the newest from recent runs.
     *
     * @return list<array<mixed>>
     */
    private function samples(Workspace $workspace, string $type): array
    {
        $outputs = WorkflowNode::query()
            ->whereHas('workflow', fn (Builder $workflows): Builder => $workflows->where('workspace_id', $workspace->id))
            ->where('type', $type)
            ->whereNotNull('pinned_data')
            ->latest('pinned_at')
            ->limit(self::SAMPLES)
            ->pluck('pinned_data')
            ->all();

        $remaining = self::SAMPLES - count($outputs);

        if ($remaining > 0) {
            $recentRuns = Run::query()->where('workspace_id', $workspace->id)->latest()->limit(self::RECENT_RUNS)->pluck('id');

            array_push($outputs, ...NodeRun::query()
                ->whereIn('run_id', $recentRuns)
                ->where('type', $type)
                ->where('status', NodeRunStatus::Completed)
                ->whereNotNull('output')
                ->latest('finished_at')
                ->limit($remaining)
                ->pluck('output')
                ->all());
        }

        return array_values(array_filter($outputs, fn (mixed $output): bool => is_array($output) && $output !== []));
    }
}
