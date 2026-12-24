<?php

declare(strict_types=1);

namespace App\Services\Skills\Sources;

use App\Data\Skills\SkillPackage;
use App\Enums\Skills\SkillSourceStatus;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Packages\SkillPackageParser;
use App\Services\Skills\Packages\SkillPackageWriter;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sync a two-way skill repository by merging three versions of each skill: the last synced, the workspace's and GitHub's.
 *
 * A skill only one side changed takes that side; one both changed differently
 * is a conflict the member resolves before the sync goes on. Workspace changes
 * are committed to the branch, GitHub's are imported, and nothing is written
 * that wouldn't read back the same.
 */
final readonly class TwoWaySkillSync
{
    public function __construct(
        private GitHubSkillRepository $repository,
        private SkillPackageParser $parser,
        private SkillPackageWriter $writer,
    ) {}

    /** Merge and publish the source's skills. */
    public function sync(SkillSource $source, SkillSync $importer, bool $force = false): void
    {
        $branch = $this->repository->branch($source);
        $sha = $this->repository->headCommit($source, $branch);
        $local = $this->snapshot($source);

        if (! $force && $sha === $source->last_commit_sha && $local == ($source->sync_baseline ?? []) && empty($source->sync_conflicts)) {
            $source->forceFill(['status' => SkillSourceStatus::Ready, 'last_synced_at' => now()])->save();

            return;
        }

        $files = $this->repository->files($source, $sha);
        $remote = $this->byPath($this->parser->parse($files, $source->path, strict: true));
        $baseline = $source->sync_baseline ?? [];
        $merged = [];
        $conflicts = [];
        $resolved = [];

        foreach (array_unique([...array_keys($baseline), ...array_keys($local), ...array_keys($remote)]) as $path) {
            $path = (string) $path;
            $base = $baseline[$path] ?? null;
            $ours = $local[$path] ?? null;
            $theirs = $remote[$path] ?? null;

            if ($ours === $theirs || $theirs === $base) {
                $merged[$path] = $ours;
            } elseif ($ours === $base) {
                $merged[$path] = $theirs;
            } else {
                $previous = array_find($source->sync_conflicts ?? [], fn (array $conflict): bool => ($conflict['path'] ?? null) === $path);

                if (($previous['local'] ?? null) === $ours && ($previous['remote'] ?? null) === $theirs && in_array($previous['resolution'] ?? null, ['local', 'remote', 'merged'], true)) {
                    $merged[$path] = match ($previous['resolution']) {
                        'local' => $ours,
                        'remote' => $theirs,
                        default => is_array($previous['merged'] ?? null) ? $this->stringMap($previous['merged']) : null,
                    };
                    $resolved[] = $previous;
                } else {
                    $conflicts[] = ['path' => $path, 'base' => $base, 'local' => $ours, 'remote' => $theirs, 'commit_sha' => $sha];
                }
            }
        }

        if ($conflicts !== []) {
            $source->forceFill(['status' => SkillSourceStatus::Conflict, 'sync_conflicts' => [...$conflicts, ...$resolved], 'last_error' => 'Both the app and GitHub changed the same skill. Resolve the conflicts before syncing.'])->save();

            return;
        }

        $present = array_filter($merged, fn (?array $value): bool => $value !== null);

        if (count($present) > SkillPackageParser::MAX_SKILLS) {
            throw new RuntimeException('A skill repository source supports at most 100 skills.');
        }

        $changes = $this->changes($merged, $remote, $files);
        $resultFiles = $files;

        foreach ($changes as $path => $content) {
            if ($content === null) {
                unset($resultFiles[$path]);

                continue;
            }

            if (strlen($content) > SkillPackageWriter::MAX_FILE_BYTES) {
                throw new RuntimeException('The exported file exceeds 256 KB.');
            }

            $resultFiles[$path] = $content;
        }

        if ($this->byPath($this->parser->parse($resultFiles, $source->path, strict: true)) != $present) {
            throw new RuntimeException('The export overlaps another skill or cannot be imported without losing content.');
        }

        if ($changes !== []) {
            $sha = $this->repository->commit($source, $branch, $sha, $changes);
        }

        DB::transaction(function () use ($source, $importer, $merged, $local, $present, $sha, $branch): void {
            foreach ($merged as $path => $desired) {
                if ($desired === ($local[$path] ?? null)) {
                    continue;
                }

                if ($desired === null) {
                    $source->skills()->where('source_path', $path)->delete();

                    continue;
                }

                $repositoryFiles = [];

                foreach ($desired as $relative => $content) {
                    $repositoryFiles[ltrim($path.'/'.$relative, '/')] = $content;
                }

                $importer->put($source, $this->parser->parse($repositoryFiles)[0] ?? throw new RuntimeException('The synced skill could not be parsed.'));
            }

            $source->unsetRelation('skills');
            $source->forceFill([
                'branch' => $branch,
                'sync_baseline' => $present,
                'sync_conflicts' => null,
                'status' => SkillSourceStatus::Ready,
                'last_error' => null,
                'last_commit_sha' => $sha,
                'last_synced_at' => now(),
                'skills_count' => $source->skills()->count(),
            ])->save();
        });
    }

    /**
     * List the skills edited here since the last sync, and any that can't be written as files.
     *
     * @return list<string>
     */
    public function pendingPaths(SkillSource $source): array
    {
        if (! $source->two_way) {
            return [];
        }

        $source->loadMissing(['skills.references', 'skills.scripts']);
        $baseline = $source->sync_baseline ?? [];
        $local = [];
        $invalid = [];

        foreach ($source->skills as $skill) {
            try {
                $local[(string) $skill->source_path] = $this->writer->files($this->writer->fromSkill($skill));
            } catch (RuntimeException) {
                $invalid[] = (string) $skill->source_path;
            }
        }

        $changed = array_filter(array_unique([...array_keys($baseline), ...array_keys($local)]), fn (string|int $path): bool => ($baseline[$path] ?? null) !== ($local[$path] ?? null));

        return array_values(array_unique(array_map(strval(...), [...$changed, ...$invalid])));
    }

    /**
     * Get the source's skills as they would be written, by folder.
     *
     * @return array<string, array<string, string>>
     */
    public function snapshot(SkillSource $source): array
    {
        $source->loadMissing(['skills.references', 'skills.scripts']);
        $snapshot = [];

        foreach ($source->skills as $skill) {
            $snapshot[(string) $skill->source_path] = $this->writer->files($this->writer->fromSkill($skill));
        }

        return $snapshot;
    }

    /**
     * Work out the file changes that make the repository match the merge.
     *
     * @param  array<string, ?array<string, string>>  $merged
     * @param  array<string, array<string, string>>  $remote
     * @param  array<string, string>  $files
     *
     * @return array<string, ?string>
     */
    private function changes(array $merged, array $remote, array $files): array
    {
        $changes = [];

        foreach ($merged as $path => $desired) {
            $current = $remote[$path] ?? null;

            if ($desired === $current) {
                continue;
            }

            foreach (array_unique([...array_keys($current ?? []), ...array_keys($desired ?? [])]) as $relative) {
                $fullPath = ltrim($path.'/'.$relative, '/');
                $this->writer->validatePath($fullPath);
                $content = $desired[$relative] ?? null;

                if ($content === ($current[$relative] ?? null)) {
                    continue;
                }

                if ($relative === 'SKILL.md' && $content !== null) {
                    $content = $this->writer->markdown($content, $files[$fullPath] ?? null);
                }

                if (! array_key_exists($relative, $current ?? []) && isset($files[$fullPath]) && $files[$fullPath] !== $content) {
                    throw new RuntimeException("Export would overwrite an unmanaged repository file: {$fullPath}.");
                }

                $changes[$fullPath] = $content;
            }
        }

        return $changes;
    }

    /**
     * Key packages by folder, as their files.
     *
     * @param  list<SkillPackage>  $packages
     *
     * @return array<string, array<string, string>>
     */
    private function byPath(array $packages): array
    {
        $byPath = [];

        foreach ($packages as $package) {
            $byPath[$package->path] = $this->writer->files($package);
        }

        return $byPath;
    }

    /**
     * Keep a stored file map's string entries.
     *
     * @param  array<mixed>  $files
     *
     * @return array<string, string>
     */
    private function stringMap(array $files): array
    {
        $map = [];

        foreach ($files as $path => $content) {
            if (is_string($path) && is_string($content)) {
                $map[$path] = $content;
            }
        }

        return $map;
    }
}
