<?php

declare(strict_types=1);

namespace App\Models\Artifacts;

use App\Enums\Artifacts\ArtifactAccess;
use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Override;

/**
 * One version of a file in Make: a document, deck, sheet, image or site that Orb, an agent or a run made, or a member uploaded.
 *
 * Versions of one piece of work share a group id; sharing is per group. The
 * subject is what it belongs to (a run, a session, a task), and sources are
 * the links it was made from. The session is the chat it was made or first sent in.
 *
 * @property int $version
 * @property int $size
 * @property ?string $session_id
 * @property ArtifactKind $kind
 * @property ArtifactOrigin $origin
 * @property ArtifactAccess $access
 * @property ?list<array{title?: string, url?: string}> $sources
 * @property ?array<string, mixed> $metadata
 * @property-read Workspace $workspace
 * @property-read ?User $creator
 */
#[Fillable(['workspace_id', 'group_id', 'version', 'title', 'filename', 'mime_type', 'size', 'kind', 'origin', 'access', 'disk', 'path', 'subject_type', 'subject_id', 'session_id', 'sources', 'metadata', 'created_by'])]
class Artifact extends Model
{
    use HasUuids;
    use SoftDeletes;

    public const int MAX_NAME_LENGTH = 255;

    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public const array TEXT_MIME_TYPES = ['text/plain', 'text/markdown', 'text/csv', 'text/html', 'text/xml', 'application/json', 'application/xml', 'text/yaml', 'application/yaml'];

    private const array PREVIEWABLE_MIME_TYPES = ['text/html', 'application/pdf', 'text/csv', 'text/plain', 'text/markdown'];

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['access' => 'restricted', 'version' => 1];

    /** Shorten a filename to what the database holds, keeping its extension. */
    public static function fitFilename(string $filename): string
    {
        if (mb_strlen($filename) <= self::MAX_NAME_LENGTH) {
            return $filename;
        }

        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $suffix = $extension === '' || mb_strlen($extension) > 20 ? '' : ".{$extension}";

        return mb_substr($filename, 0, self::MAX_NAME_LENGTH - mb_strlen($suffix)).$suffix;
    }

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get who made or uploaded it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get what it belongs to.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get every version of the same work, newest first.
     *
     * @return HasMany<self, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'group_id', 'group_id')->orderByDesc('version');
    }

    /**
     * Get who it is shared with.
     *
     * @return HasMany<ArtifactShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(ArtifactShare::class, 'group_id', 'group_id');
    }

    /** Determine whether a member may open it: whoever made any of its versions, a manager, anyone when the workspace can, or someone it is shared with. */
    public function isAccessibleBy(User $user, bool $canManage): bool
    {
        return $canManage
            || $this->created_by === $user->id
            || $this->access === ArtifactAccess::Workspace
            || $this->versions()->where('created_by', $user->id)->exists()
            || $this->shares()->where('user_id', $user->id)->exists();
    }

    /** Determine whether a browser can show it safely in place. */
    public function isPreviewable(): bool
    {
        return in_array($this->mime_type, [...self::IMAGE_MIME_TYPES, ...self::PREVIEWABLE_MIME_TYPES], true);
    }

    /** Get it as a file a model can read: an image, its text, or the document itself. */
    public function toPromptAttachment(): Image|Document
    {
        if (in_array($this->mime_type, self::IMAGE_MIME_TYPES, true)) {
            return Image::fromStorage($this->path, $this->disk)->withMimeType($this->mime_type)->as($this->filename);
        }

        if (in_array($this->mime_type, self::TEXT_MIME_TYPES, true)) {
            return Document::fromString((string) Storage::disk($this->disk)->get($this->path), 'text/plain')->as($this->filename);
        }

        return Document::fromStorage($this->path, $this->disk)->withMimeType($this->mime_type)->as($this->filename);
    }

    /**
     * Keep only the newest version of each piece of work.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function latestVersions(Builder $query): void
    {
        // Looked up per row on the (group_id, version) index, so a listing never groups every workspace's files.
        $query->whereNotExists(fn (QueryBuilder $newer): QueryBuilder => $newer
            ->from('artifacts as newer')
            ->whereColumn('newer.group_id', 'artifacts.group_id')
            ->whereColumn('newer.version', '>', 'artifacts.version')
            ->whereNull('newer.deleted_at'));
    }

    /**
     * Keep only what a member may open.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function accessibleBy(Builder $query, User $user, bool $canManage): void
    {
        if ($canManage) {
            return;
        }

        $query->where(fn (Builder $access): Builder => $access
            ->where('artifacts.access', ArtifactAccess::Workspace)
            ->orWhere('artifacts.created_by', $user->id)
            ->orWhereIn('artifacts.group_id', self::query()->select('group_id')->where('created_by', $user->id))
            ->orWhereIn('artifacts.group_id', ArtifactShare::query()->select('group_id')->where('user_id', $user->id)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'size' => 'integer',
            'kind' => ArtifactKind::class,
            'origin' => ArtifactOrigin::class,
            'access' => ArtifactAccess::class,
            'sources' => 'array',
            'metadata' => 'array',
        ];
    }
}
