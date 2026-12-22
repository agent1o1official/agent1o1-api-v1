<?php

declare(strict_types=1);

namespace App\Data\Integrations;

/**
 * Where a node runs: the workspace, the person it runs for, and what earlier steps produced.
 *
 * Runs and agents build it; nodes never see a run itself.
 */
final readonly class NodeContext
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function __construct(
        public string $workspaceId,
        public ?string $userId = null,
        public ?string $runId = null,
        public array $input = [],
        public ?string $stepRunId = null,
    ) {}
}
