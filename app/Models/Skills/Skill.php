<?php

declare(strict_types=1);

namespace App\Models\Skills;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Skills\SkillIsSynced;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Override;

/**
 * A reusable playbook an agent loads when a task calls for it: instructions, reference material and helper scripts.
 *
 * A skill synced one way from a repository is changed there, not here. Its version
 * goes up whenever what an agent reads of it changes.
 *
 * @property ?list<string> $tags
 */
#[Fillable(['workspace_id', 'skill_source_id', 'source_path', 'created_by', 'name', 'slug', 'description', 'category', 'icon', 'color', 'tags', 'instructions', 'is_shared', 'version', 'origin_url', 'source_name'])]
class Skill extends Model
{
    use HasUuids;
    use SoftDeletes;

    public const array CATEGORIES = ['General', 'Research', 'Data', 'Communication', 'Automation', 'Development', 'Content'];

    public const array ICONS = ['Puzzle', 'Wrench01', 'Zap', 'Sparkles', 'AiMagic', 'Idea01', 'Tools'];

    public const array COLORS = ['#6366F1', '#7C3AED', '#D97706', '#10A37F', '#EC4899', '#0EA5E9', '#EF4444'];

    public const int DESCRIPTION_MAX_LENGTH = 500;

    public const int INSTRUCTIONS_MAX_LENGTH = 50000;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'skill_source_id' => null,
        'source_path' => null,
        'source_name' => null,
        'description' => null,
        'category' => null,
        'icon' => null,
        'color' => null,
        'tags' => null,
        'is_shared' => false,
        'version' => 1,
        'origin_url' => null,
    ];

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
     * Get its reference material, in order.
     *
     * @return HasMany<SkillReference, $this>
     */
    public function references(): HasMany
    {
        return $this->hasMany(SkillReference::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Get its helper scripts.
     *
     * @return HasMany<SkillScript, $this>
     */
    public function scripts(): HasMany
    {
        return $this->hasMany(SkillScript::class);
    }

    /**
     * Get the repository it is synced from.
     *
     * @return BelongsTo<SkillSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(SkillSource::class, 'skill_source_id');
    }

    /**
     * Get a name no other skill of the workspace has in any case, numbering the one given when it is taken.
     */
    public static function uniqueName(string $workspaceId, string $name, ?string $ignoreId = null): string
    {
        $taken = self::query()
            ->where('workspace_id', $workspaceId)
            ->when($ignoreId !== null, fn (Builder $query): Builder => $query->whereKeyNot($ignoreId))
            ->pluck('name')
            ->map(fn (mixed $other): string => Str::lower(is_string($other) ? $other : ''))
            ->all();
        $candidate = $name;

        for ($number = 2; in_array(Str::lower($candidate), $taken, true); $number++) {
            $candidate = Str::limit($name, 245, '')." ({$number})";
        }

        return $candidate;
    }

    /**
     * Determine whether a member of its workspace may see and change it.
     *
     * A private skill is only its creator's; once that account is gone, it passes to those who manage skills.
     */
    public function isVisibleTo(User $user, Workspace $workspace): bool
    {
        return $this->is_shared
            || $this->created_by === $user->id
            || ($this->created_by === null && $workspace->allows($user, Permission::AgentSkillManage));
    }

    /**
     * Keep the skills isVisibleTo() allows; without a member, only the shared ones.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user, Workspace $workspace): void
    {
        $query->where(function (Builder $query) use ($user, $workspace): void {
            $query->where('is_shared', true);

            if (! $user instanceof User) {
                return;
            }

            $query->orWhere('created_by', $user->id);

            if ($workspace->allows($user, Permission::AgentSkillManage)) {
                $query->orWhereNull('created_by');
            }
        });
    }

    /** Determine whether it is synced from a repository. */
    public function isSynced(): bool
    {
        return $this->skill_source_id !== null;
    }

    /**
     * Refuse a change to what the skill says while it is synced one way from a repository.
     *
     * A skill of a two-way source is edited here and published on the next sync.
     *
     * @throws SkillIsSynced
     */
    public function ensureEditable(): void
    {
        if ($this->isSynced() && $this->source?->two_way !== true) {
            throw new SkillIsSynced;
        }
    }

    /** Get the skill as an agent reads it: its instructions, then each reference. */
    public function toPrompt(): string
    {
        $references = $this->references->map(fn (SkillReference $reference): string => "## Reference: {$reference->title}\n{$reference->content}")->implode("\n\n");

        return trim("# Skill: {$this->name}\n{$this->instructions}\n\n{$references}");
    }

    /** Count a change to what agents read of it. */
    public function bumpVersion(): void
    {
        $this->increment('version');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'is_shared' => 'boolean',
            'version' => 'integer',
        ];
    }
}
