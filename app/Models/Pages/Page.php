<?php

declare(strict_types=1);

namespace App\Models\Pages;

use App\Enums\Pages\PageAccess;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Override;

/**
 * A page on top of a Playbook: a form for its inputs and a place for its result, so people use the Playbook without opening it.
 *
 * `content` is the draft; `published_content` is what visitors see, copied on
 * publish, so an edit in progress never shows on a live page. Both are always
 * in the shape PageSchema::normalize() returns. `public_token` is the page's
 * link, answering only when `access` is public; rotating it breaks the old link.
 *
 * @property array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>} $content
 * @property ?array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>} $published_content
 * @property ?array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>} $variant_content
 * @property ?array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>} $published_variant_content
 * @property int $variant_split
 * @property int $draft_revision
 * @property PageAccess $access
 * @property ?string $password
 * @property string $public_token
 * @property bool $is_enabled
 * @property ?int $max_runs_per_day
 * @property bool $hide_from_search
 * @property ?CarbonImmutable $published_at
 * @property-read Workspace $workspace
 * @property-read ?Workflow $workflow
 * @property-read ?User $creator
 * @property-read ?User $publisher
 */
#[Fillable(['workspace_id', 'workflow_id', 'created_by', 'name', 'description', 'content', 'access', 'is_enabled', 'max_runs_per_day', 'share_title', 'share_description', 'share_image_url', 'hide_from_search', 'variant_content', 'variant_split'])]
#[Hidden(['password'])]
class Page extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['access' => 'workspace', 'is_enabled' => true, 'variant_split' => 50, 'draft_revision' => 0, 'hide_from_search' => false];

    /** Give each page a link, and move the draft revision on whenever a draft changes. */
    #[Override]
    protected static function booted(): void
    {
        static::creating(function (self $page): void {
            if (! isset($page->attributes['public_token'])) {
                $page->public_token = self::newToken();
            }
        });

        static::updating(function (self $page): void {
            if ($page->isDirty(['content', 'variant_content'])) {
                $page->draft_revision = Cast::int($page->getOriginal('draft_revision')) + 1;
            }
        });
    }

    /** Make a fresh link token. */
    public static function newToken(): string
    {
        return Str::random(32);
    }

    /** Determine whether it is live. */
    public function isPublished(): bool
    {
        return $this->published_content !== null;
    }

    /** Determine whether strangers can open it at its link: switched on, shared beyond the workspace, and live. */
    public function isPubliclyAvailable(): bool
    {
        return $this->is_enabled && $this->access->isPublic() && $this->isPublished();
    }

    /** Determine whether an A/B test is live. */
    public function isTestingVariant(): bool
    {
        return $this->published_variant_content !== null;
    }

    /**
     * Get the content of a version, live or draft.
     *
     * @return ?array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>}
     */
    public function contentFor(string $variant, bool $published = true): ?array
    {
        if ($variant === 'b') {
            return $published ? $this->published_variant_content : $this->variant_content;
        }

        return $published ? $this->published_content : $this->content;
    }

    /** Determine whether the draft differs from what visitors see. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->published_content === null
            || json_encode($this->content) !== json_encode($this->published_content)
            || json_encode($this->variant_content) !== json_encode($this->published_variant_content);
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
     * Get the Playbook it runs, even from the trash.
     *
     * @return BelongsTo<Workflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class)->withTrashed();
    }

    /**
     * Get who made it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the times it was used.
     *
     * @return HasMany<PageSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(PageSubmission::class);
    }

    /**
     * Get what visitors did on it.
     *
     * @return HasMany<PageEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PageEvent::class);
    }

    /**
     * Get who published it last.
     *
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Get the page's public link in the app, where visitors open it.
     */
    public function publicUrl(): string
    {
        return rtrim(config()->string('app.frontend_url'), '/')."/p/{$this->public_token}";
    }

    /**
     * Get who a visitor's run goes as: whoever published the page, or else made it, while still a member, or else the workspace's owner.
     */
    public function actingUser(): ?User
    {
        foreach ([$this->publisher, $this->creator] as $candidate) {
            if ($candidate instanceof User && $this->workspace->roleOf($candidate) !== null) {
                return $candidate;
            }
        }

        return $this->workspace->owner;
    }

    /**
     * Get its builder comments.
     *
     * @return HasMany<PageComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(PageComment::class);
    }

    /**
     * Get the AI designs asked for it.
     *
     * @return HasMany<PageGeneration, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(PageGeneration::class);
    }

    /**
     * Get its saved versions.
     *
     * @return HasMany<PageVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => 'array',
            'published_content' => 'array',
            'variant_content' => 'array',
            'published_variant_content' => 'array',
            'variant_split' => 'integer',
            'draft_revision' => 'integer',
            'published_at' => 'datetime',
            'access' => PageAccess::class,
            'password' => 'hashed',
            'is_enabled' => 'boolean',
            'hide_from_search' => 'boolean',
            'max_runs_per_day' => 'integer',
        ];
    }
}
