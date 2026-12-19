<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use App\Exceptions\ApiException;

/** Thrown when a draft is saved from a copy that is no longer current, so the editor can reload or overwrite on purpose. */
final class WorkflowGraphConflict extends ApiException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('This workflow was changed somewhere else since you opened it. Reload to see the latest version, or keep your copy to replace it.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }

    /**
     * Get the version now saved.
     *
     * @return array{graph_version: int}
     */
    public function errors(): array
    {
        return ['graph_version' => $this->currentVersion];
    }
}
