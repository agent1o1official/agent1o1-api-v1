<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Artifacts\CsvGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Store a file as an artifact: a new piece of work, or the next version of one when its group is given.
 *
 * The bytes land at a private staging path first and move into place only
 * once this store wins its version number, so two stores at once never
 * overwrite each other.
 */
final readonly class StoreArtifact
{
    private const int VERSION_ATTEMPTS = 5;

    /**
     * Store it.
     *
     * @param  list<array{title?: string, url?: string}>  $sources
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        Workspace $workspace,
        string $filename,
        string $mimeType,
        string|SplFileInfo $contents,
        ArtifactOrigin $origin,
        ?User $createdBy = null,
        ?string $title = null,
        ?ArtifactKind $kind = null,
        ?string $groupId = null,
        ?Model $subject = null,
        array $sources = [],
        array $metadata = [],
        ?string $sessionId = null,
    ): Artifact {
        $filename = Artifact::fitFilename($filename);
        $title = $title === null ? null : mb_substr($title, 0, Artifact::MAX_NAME_LENGTH);
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // What a model writes may echo a web page or an email, so a spreadsheet must not run it as a formula.
        if ($origin === ArtifactOrigin::Made && is_string($contents) && ($mimeType === 'text/csv' || in_array($extension, ['csv', 'tsv'], true))) {
            $contents = CsvGuard::protect($contents, $extension === 'tsv' ? "\t" : ',');
        }

        $disk = config()->string('artifacts.disk');
        $staging = "artifacts/{$workspace->id}/.incoming/".Str::uuid7();
        if ($contents instanceof SplFileInfo) {
            $stream = fopen($contents->getRealPath() ?: $contents->getPathname(), 'r');

            if ($stream === false) {
                throw new RuntimeException("Could not read [{$filename}].");
            }

            Storage::disk($disk)->put($staging, $stream);

            // Some storage adapters close the stream themselves once it is uploaded.
            if (is_resource($stream)) {
                fclose($stream);
            }
        } else {
            Storage::disk($disk)->put($staging, $contents);
        }

        try {
            $artifact = $this->createVersion($workspace, $filename, $mimeType, $contents, $disk, $origin, $createdBy, $title, $kind, $groupId, $subject, $sources, $metadata, $sessionId);

            $this->publish($artifact, $disk, $staging, $filename);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($staging);

            throw $exception;
        }

        return $artifact;
    }

    /**
     * Move the staged bytes into place, or take the new version back so the group keeps its previous latest file.
     *
     * @throws Throwable
     */
    private function publish(Artifact $artifact, string $disk, string $staging, string $filename): void
    {
        try {
            if (Storage::disk($disk)->move($staging, $artifact->path)) {
                return;
            }

            $failure = new RuntimeException("Could not store [{$filename}].");
        } catch (Throwable $exception) {
            $failure = $exception;
        }

        $artifact->forceDelete();

        try {
            Storage::disk($disk)->delete($artifact->path);
        } catch (Throwable $exception) {
            report($exception);
        }

        throw $failure;
    }

    /**
     * Record the next version, retrying when another store took the number first.
     *
     * @param  list<array{title?: string, url?: string}>  $sources
     * @param  array<string, mixed>  $metadata
     */
    private function createVersion(Workspace $workspace, string $filename, string $mimeType, string|SplFileInfo $contents, string $disk, ArtifactOrigin $origin, ?User $createdBy, ?string $title, ?ArtifactKind $kind, ?string $groupId, ?Model $subject, array $sources, array $metadata, ?string $sessionId): Artifact
    {
        for ($attempt = 1; ; $attempt++) {
            $previous = $groupId === null ? null : Artifact::withTrashed()->where('workspace_id', $workspace->id)->where('group_id', $groupId)->orderByDesc('version')->first();
            if ($previous?->trashed() === true) {
                Artifact::withTrashed()->where('workspace_id', $workspace->id)->where('group_id', $previous->group_id)->restore();
            }

            $group = $previous->group_id ?? (string) Str::uuid7();
            $version = ($previous->version ?? 0) + 1;
            $safeName = Str::limit((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename), 120, '');

            try {
                return DB::transaction(fn (): Artifact => Artifact::query()->create([
                    'workspace_id' => $workspace->id,
                    'group_id' => $group,
                    'version' => $version,
                    'title' => $title ?? $previous->title ?? mb_substr(pathinfo($filename, PATHINFO_FILENAME), 0, Artifact::MAX_NAME_LENGTH),
                    'filename' => $filename,
                    'mime_type' => $mimeType,
                    'size' => $contents instanceof SplFileInfo ? (int) $contents->getSize() : strlen($contents),
                    'kind' => $kind ?? ArtifactKind::fromMimeType($mimeType),
                    'origin' => $origin,
                    'access' => $previous->access ?? 'restricted',
                    'disk' => $disk,
                    'path' => "artifacts/{$workspace->id}/{$group}/v{$version}-{$safeName}",
                    'subject_type' => $subject?->getMorphClass() ?? $previous?->subject_type,
                    'subject_id' => $subject?->getKey() ?? $previous?->subject_id,
                    'session_id' => $sessionId ?? $previous?->session_id,
                    'sources' => $sources === [] ? null : $sources,
                    'metadata' => $metadata === [] ? null : $metadata,
                    'created_by' => $createdBy?->id,
                ]));
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= self::VERSION_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }
}
