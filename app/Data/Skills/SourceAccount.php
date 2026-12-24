<?php

declare(strict_types=1);

namespace App\Data\Skills;

use App\Enums\Skills\SourceAccountOutcome;

/** A skill repository that has a GitHub account, and what detaching it would do. */
final readonly class SourceAccount
{
    public function __construct(
        public string $sourceId,
        public string $workspaceId,
        public string $repo,
        public string $account,
        public string $scope,
        public SourceAccountOutcome $outcome,
    ) {}
}
