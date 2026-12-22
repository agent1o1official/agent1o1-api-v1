<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Data\Skills\SourceAccount;
use App\Enums\Skills\SourceAccountOutcome;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Sources\GitHubSkillRepository;
use App\Services\Skills\Sources\SkillSync;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * List the skill repositories that have a GitHub account, and detach it where the source works without one.
 *
 * Only a one-way source of a public repository does: a two-way or forking source publishes with its account.
 */
final readonly class ReviewSkillSourceAccounts
{
    /** Create a new action instance. */
    public function __construct(private GitHubSkillRepository $repository) {}

    /**
     * Review them, detaching only when asked.
     *
     * @return list<SourceAccount>
     */
    public function handle(bool $detach, ?CarbonImmutable $connectedBefore = null): array
    {
        $query = SkillSource::query()->with('credential')->whereNotNull('connector_credential_id');

        if ($connectedBefore instanceof CarbonImmutable) {
            $query->where('created_at', '<', $connectedBefore);
        }

        $reviewed = [];

        foreach ($query->lazyById() as $source) {
            $reviewed[] = new SourceAccount(
                $source->id,
                $source->workspace_id,
                $source->repo,
                $source->credential->name ?? '',
                $source->credential->scope->value ?? '',
                $this->review($source, $detach),
            );
        }

        return $reviewed;
    }

    /** Decide what can be done with one source's account, and do it when asked. */
    private function review(SkillSource $source, bool $detach): SourceAccountOutcome
    {
        if ($this->publishes($source)) {
            return SourceAccountOutcome::PublishesWithIt;
        }

        $public = $this->repository->isPublic($source->repo);

        if ($public !== true) {
            return $public === false ? SourceAccountOutcome::Private : SourceAccountOutcome::Unverified;
        }

        if (! $detach) {
            return SourceAccountOutcome::Detachable;
        }

        $outcome = Cache::lock(SkillSync::lockName($source->id), SkillSync::LOCK_SECONDS)->get(function () use ($source): SourceAccountOutcome {
            $source->refresh();

            if ($this->publishes($source)) {
                return SourceAccountOutcome::PublishesWithIt;
            }

            $source->forceFill(['connector_credential_id' => null])->save();

            return SourceAccountOutcome::Detached;
        });

        return $outcome instanceof SourceAccountOutcome ? $outcome : SourceAccountOutcome::Busy;
    }

    /** Determine whether the source writes to GitHub, or is about to. */
    private function publishes(SkillSource $source): bool
    {
        return $source->two_way || $source->fork_request !== null;
    }
}
