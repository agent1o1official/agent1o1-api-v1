<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Services\Agents\Evaluations\EvalRuns;
use App\Services\Agents\Reflection\ReflectionReviews;

/**
 * Fail eval cases and reviews whose worker died, so they don't read as running for good.
 */
final readonly class FailStuckAgentWork
{
    /**
     * Create a new action instance.
     */
    public function __construct(private EvalRuns $evals, private ReflectionReviews $reviews) {}

    /**
     * Handle the stuck work and get how many eval cases and reviews failed.
     *
     * @return array{eval_cases: int, reviews: int}
     */
    public function handle(): array
    {
        $before = now()->subMinutes(config()->integer('agents.stuck_after_minutes'));

        return ['eval_cases' => $this->evals->failStuck($before), 'reviews' => $this->reviews->failStuck($before)];
    }
}
