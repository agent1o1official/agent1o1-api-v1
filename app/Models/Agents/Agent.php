<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Data\Agents\AgentSettings;
use App\Enums\Agents\AgentAutonomy;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workflows\Folder;
use App\Models\Workflows\Tag;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Override;

/**
 * A worker agent: its draft (instructions, model, autonomy and tools) is edited freely, and publishing fixes it as a numbered version that triggers and channels run.
 *
 * @property AgentAutonomy $autonomy
 * @property ?array<string, mixed> $settings
 * @property ?array{source: string, strict?: bool} $model_source where its model runs, else as the workspace chose
 * @property bool $test_mode whether what it would do is only simulated, live and unpublished alike
 * @property-read Workspace $workspace
 * @property-read ?Folder $folder
 * @property-read ?ModelCatalog $modelCatalog
 * @property-read ?AgentVersion $currentVersion
 * @property-read ?User $creator
 */
#[Fillable(['workspace_id', 'folder_id', 'name', 'slug', 'description', 'instructions', 'model_catalog_id', 'model_source', 'autonomy', 'settings', 'test_mode', 'icon', 'color', 'created_by'])]
class Agent extends Model
{
    use HasUuids, SoftDeletes;

    /** @var list<string> */
    public const array ICONS = [
        'bot', 'brain', 'sparkles', 'search', 'target', 'shield', 'rocket', 'layers', 'flame', 'sliders-horizontal',
        'users', 'database', 'calendar-days', 'file-text', 'mail', 'megaphone', 'chart-line', 'headphones', 'code',
    ];

    /** @var list<string> */
    public const array COLORS = ['purple', 'green', 'blue', 'teal', 'orange', 'red', 'rainbow'];

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['autonomy' => 'ask'];

    /** Determine whether it has a published version. */
    public function isPublished(): bool
    {
        return $this->current_version_id !== null;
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
     * Get its folder.
     *
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Get the model it runs on, when it has its own.
     *
     * @return BelongsTo<ModelCatalog, $this>
     */
    public function modelCatalog(): BelongsTo
    {
        return $this->belongsTo(ModelCatalog::class);
    }

    /**
     * Get its draft's tools.
     *
     * @return HasMany<AgentTool, $this>
     */
    public function tools(): HasMany
    {
        return $this->hasMany(AgentTool::class);
    }

    /**
     * Get its published versions.
     *
     * @return HasMany<AgentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class);
    }

    /**
     * Get the version triggers and channels run.
     *
     * @return BelongsTo<AgentVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AgentVersion::class, 'current_version_id');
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
     * Get the tags labelling it.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'agent_tag');
    }

    /** Get its draft's abilities and model settings. */
    public function abilities(): AgentSettings
    {
        return AgentSettings::from($this->settings ?? []);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'autonomy' => AgentAutonomy::class,
            'settings' => 'array',
            'model_source' => 'array',
            'test_mode' => 'boolean',
        ];
    }
}
