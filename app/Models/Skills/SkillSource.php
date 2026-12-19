<?php

declare(strict_types=1);

namespace App\Models\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A GitHub repository folder a workspace syncs skills from, one way, or two ways so edits here are published back.
 *
 * Each skill is a folder with a SKILL.md. Two-way sources keep the last
 * synced files as their baseline, to tell who changed what since.
 *
 * @property SkillSourceStatus $status
 * @property ?array<string, array<string, string>> $sync_baseline
 * @property ?list<array<string, mixed>> $sync_conflicts
 * @property ?array{repo: string, branch: string, credential_id: string} $fork_request
 * @property ?CarbonImmutable $last_synced_at
 * @property-read Workspace $workspace
 * @property-read ?ConnectorCredential $credential
 */
#[Fillable(['workspace_id', 'created_by', 'connector_credential_id', 'repo', 'branch', 'path', 'is_shared', 'status', 'two_way', 'publish_once'])]
class SkillSource extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'connector_credential_id' => null,
        'branch' => null,
        'path' => null,
        'status' => 'pending',
        'is_shared' => true,
        'skills_count' => 0,
        'two_way' => false,
        'publish_once' => false,
        'last_error' => null,
        'last_commit_sha' => null,
        'last_synced_at' => null,
        'sync_baseline' => null,
        'sync_conflicts' => null,
        'repository_private' => null,
        'upstream_repo' => null,
        'upstream_branch' => null,
        'fork_request' => null,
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
     * Get the GitHub account it reads and publishes with; public repositories need none to read.
     *
     * @return BelongsTo<ConnectorCredential, $this>
     */
    public function credential(): BelongsTo
    {
        return $this->belongsTo(ConnectorCredential::class, 'connector_credential_id');
    }

    /**
     * Get the skills it syncs.
     *
     * @return HasMany<Skill, $this>
     */
    public function skills(): HasMany
    {
        return $this->hasMany(Skill::class);
    }

    /** Get its address on GitHub, or a folder's within it. */
    public function url(?string $path = null): string
    {
        $path = trim($path ?? (string) $this->path, '/');

        return "https://github.com/{$this->repo}".($this->branch !== null || $path !== '' ? '/tree/'.($this->branch ?? 'HEAD').($path !== '' ? "/{$path}" : '') : '');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SkillSourceStatus::class,
            'two_way' => 'boolean',
            'publish_once' => 'boolean',
            'repository_private' => 'boolean',
            'fork_request' => 'array',
            'sync_baseline' => 'array',
            'sync_conflicts' => 'array',
            'is_shared' => 'boolean',
            'last_synced_at' => 'datetime',
            'skills_count' => 'integer',
        ];
    }
}
