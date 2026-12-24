<?php

declare(strict_types=1);

namespace App\Services\Skills\Sources;

use App\Data\Skills\SkillPackage;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Skills\SkillSourceStatus;
use App\Exceptions\ApiException;
use App\Exceptions\Skills\SkillPublishBlocked;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Packages\SkillPackageParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Sync a skill repository into the workspace's skills, one sync per source at a time.
 *
 * A one-way source is re-imported when its branch moved: new and changed skills
 * are written, and skills the repository dropped are removed. A two-way source
 * goes through TwoWaySkillSync. A failure is kept on the source.
 */
final readonly class SkillSync
{
    public const int LOCK_SECONDS = 360;

    public function __construct(
        private GitHubSkillRepository $repository,
        private SkillPackageParser $parser,
    ) {}

    /** Get the lock that keeps one sync, or one edit, on a source at a time. */
    public static function lockName(string $sourceId): string
    {
        return 'skill-source:'.$sourceId;
    }

    /** Sync the source; false when a sync or an edit holds it already. */
    public function sync(SkillSource $source, bool $force = false): bool
    {
        return Cache::lock(self::lockName($source->id), self::LOCK_SECONDS)->get(function () use ($source, $force): bool {
            $source->refresh();
            $this->run($source, $force);

            return true;
        }) === true;
    }

    /** Write one skill package as a workspace skill, restoring it when it was removed. */
    public function put(SkillSource $source, SkillPackage $package): void
    {
        $skill = Skill::withTrashed()->where('skill_source_id', $source->id)->where('source_path', $package->path)->first();

        $restoring = $skill?->trashed() === true;

        if ($skill === null) {
            $skill = new Skill(['workspace_id' => $source->workspace_id, 'created_by' => $source->created_by, 'slug' => Str::limit(Str::slug($package->name), 248, '').'-'.Str::lower(Str::random(6)), 'is_shared' => $source->is_shared, 'skill_source_id' => $source->id, 'source_path' => $package->path]);
        } elseif ($skill->trashed()) {
            $skill->restore();
        }

        if ($skill->exists && $this->promptContent($skill) !== $this->packageContent($package)) {
            $skill->version++;
        }

        // A name already taken here is numbered; the repository keeps its own, remembered in source_name.
        if (! $skill->exists || $restoring || ($skill->source_name ?? $skill->name) !== $package->name) {
            $name = Skill::uniqueName($source->workspace_id, $package->name, $skill->id);
            $skill->fill(['name' => $name, 'source_name' => $name === $package->name ? null : $package->name]);
        }

        $skill->fill(['description' => $package->description, 'instructions' => $package->instructions])->save();

        $skill->references()->whereNotIn('title', array_column($package->references, 'title'))->delete();
        $skill->scripts()->whereNotIn('name', array_column($package->scripts, 'name'))->delete();

        foreach ($package->references as $sortOrder => $reference) {
            $skill->references()->updateOrCreate(['title' => $reference['title']], ['content' => $reference['content'], 'sort_order' => $sortOrder]);
        }

        foreach ($package->scripts as $script) {
            $skill->scripts()->updateOrCreate(['name' => $script['name']], ['language' => $script['language'], 'code' => $script['code']]);
        }
    }

    /**
     * Get what an agent reads of an existing skill: its instructions, then each reference in order.
     *
     * @return array{string, list<array{string, string}>}
     */
    private function promptContent(Skill $skill): array
    {
        $references = [];

        foreach ($skill->references()->orderBy('sort_order')->get() as $reference) {
            $references[] = [$reference->title, $reference->content];
        }

        return [$skill->instructions, $references];
    }

    /**
     * Get what an agent would read of the package: its instructions, then each reference in order.
     *
     * @return array{string, list<array{string, string}>}
     */
    private function packageContent(SkillPackage $package): array
    {
        return [$package->instructions, array_map(fn (array $reference): array => [$reference['title'], $reference['content']], $package->references)];
    }

    /** Run the sync, with the lock held. */
    private function run(SkillSource $source, bool $force): void
    {
        $source->forceFill(['status' => SkillSourceStatus::Syncing, 'last_error' => null])->save();

        try {
            $this->assertAccountStillBelongs($source);

            if ($source->fork_request !== null && ! resolve(SkillForks::class)->complete($source)) {
                return;
            }

            if ($source->two_way) {
                resolve(TwoWaySkillSync::class)->sync($source, $this, $force);

                if ($source->publish_once && $source->status === SkillSourceStatus::Ready) {
                    resolve(SkillSources::class)->disconnect($source, keepSkills: true);
                }

                return;
            }

            $sha = $this->repository->headCommit($source, $this->repository->branch($source));

            if (! $force && $sha === $source->last_commit_sha) {
                $source->forceFill(['status' => SkillSourceStatus::Ready, 'last_synced_at' => now()])->save();

                return;
            }

            $packages = $this->parser->parse($this->repository->files($source, $sha), $source->path);

            DB::transaction(function () use ($source, $packages): void {
                foreach ($packages as $package) {
                    $this->put($source, $package);
                }

                $source->skills()->whereNotIn('source_path', array_map(fn (SkillPackage $package): string => $package->path, $packages))->delete();
            });

            $source->forceFill(['status' => SkillSourceStatus::Ready, 'last_commit_sha' => $sha, 'last_synced_at' => now(), 'skills_count' => $source->skills()->count()])->save();
        } catch (Throwable $e) {
            report($e);
            $source->forceFill(['status' => $e instanceof SkillPublishBlocked ? SkillSourceStatus::CannotPublish : SkillSourceStatus::Failed, 'last_error' => Str::limit(self::failure($e), 500)])->save();
        }
    }

    /**
     * Stop a source using the personal account of someone who has left the workspace.
     *
     * @throws RuntimeException
     */
    private function assertAccountStillBelongs(SkillSource $source): void
    {
        $credential = $source->credential;
        $owner = $credential?->scope === ConnectorCredentialScope::Personal ? User::query()->find($credential->created_by) : null;

        if ($owner !== null && ! $source->workspace->isMember($owner)) {
            throw new RuntimeException('The member whose GitHub account this uses has left the workspace. Choose another account.');
        }
    }

    /** Get a failure message fit to show the member. */
    public static function failure(Throwable $e): string
    {
        // A database error is a RuntimeException too, but its message holds SQL and values.
        return ($e instanceof ApiException || $e instanceof RuntimeException) && ! $e instanceof PDOException ? $e->getMessage() : 'Something went wrong syncing this repository. Try syncing it again.';
    }
}
