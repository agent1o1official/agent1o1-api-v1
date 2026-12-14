<?php

declare(strict_types=1);

namespace App\Contracts\Workflows;

use Carbon\CarbonInterface;

/** Something that spends a workspace's credits and can say which of its items spent the most, such as agents. */
interface ReportsCreditUse
{
    /** Get the key its list is shown under, such as top_agents. */
    public function key(): string;

    /**
     * Get the items that spent the most since a moment.
     *
     * @return list<array{id: string, name: string, credits: int, count: int}>
     */
    public function top(string $workspaceId, CarbonInterface $since, int $limit): array;
}
