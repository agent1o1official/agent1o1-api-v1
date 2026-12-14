<?php

declare(strict_types=1);

namespace App\Services\Workflows\Usage;

use App\Contracts\Workflows\ReportsCreditUse;
use Illuminate\Container\Attributes\Singleton;

/** Know what else, beyond workflows, can report where a workspace's credits went. */
#[Singleton]
final class CreditUseReporters
{
    /** @var array<string, ReportsCreditUse> */
    private array $reporters = [];

    /** Add one. */
    public function register(ReportsCreditUse $reporter): void
    {
        $this->reporters[$reporter->key()] = $reporter;
    }

    /**
     * Get them all.
     *
     * @return array<string, ReportsCreditUse>
     */
    public function all(): array
    {
        return $this->reporters;
    }
}
