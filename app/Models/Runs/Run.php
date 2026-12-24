<?php

declare(strict_types=1);

namespace App\Models\Runs;

use App\Enums\Runs\RunStatus;
use App\Events\Runs\RunCompleted;
use App\Events\Runs\RunFailed;
use App\Events\Runs\RunStateChanged;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Override;

/**
 * One run of a workflow or an agent: its input and output, its steps, and the credits it has used.
 *
 * What ran is the runnable, a workflow, agent session or other engine record.
 * A run can start child runs, such as a loop's iterations or a sub-workflow.
 *
 * @property RunStatus $status
 * @property ?array<string, mixed> $input
 * @property ?array<string, mixed> $output
 * @property ?array<string, mixed> $agent_context
 * @property ?list<string> $breakpoints
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Workspace $workspace
 * @property-read ?Run $parentRun
 */
#[Fillable(['workspace_id', 'runnable_type', 'runnable_id', 'workflow_id', 'workflow_version_id', 'parent_run_id', 'parent_node_id', 'loop_index', 'environment_id', 'status', 'trigger_type', 'input', 'output', 'error', 'triggered_by', 'started_at', 'finished_at', 'retried_from_run_id', 'trigger_event_id', 'agent_context', 'entry_node_key', 'breakpoints', 'step_through'])]
class Run extends Model
{
    use HasUuids;

    public const string WORKFLOW_RUNNABLE = 'workflow';

    public const string AGENT_RUNNABLE = 'agent_conversation';

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'pending',
        'trigger_type' => 'manual',
        'step_through' => false,
        'credits_accrued' => 0,
    ];

    /** Tell live screens about each new run and each change of status. */
    #[Override]
    protected static function booted(): void
    {
        static::created(function (self $run): void {
            event(new RunStateChanged($run));
        });

        static::updated(function (self $run): void {
            if ($run->wasChanged('status')) {
                event(new RunStateChanged($run));
            }
        });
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
     * Get what ran.
     *
     * @return MorphTo<Model, $this>
     */
    public function runnable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get a run's id and those of the runs it is inside of, the outermost last.
     *
     * @return non-empty-list<string>
     */
    public static function lineageOf(string $id): array
    {
        $lineage = [$id];

        while (is_string($parent = self::query()->whereKey(end($lineage))->value('parent_run_id')) && ! in_array($parent, $lineage, true)) {
            $lineage[] = $parent;
        }

        return $lineage;
    }

    /**
     * Get the run that started this one.
     *
     * @return BelongsTo<self, $this>
     */
    public function parentRun(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_run_id');
    }

    /**
     * Get the runs this one started.
     *
     * @return HasMany<self, $this>
     */
    public function childRuns(): HasMany
    {
        return $this->hasMany(self::class, 'parent_run_id');
    }

    /**
     * Get the run this one retried.
     *
     * @return BelongsTo<self, $this>
     */
    public function retriedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retried_from_run_id');
    }

    /**
     * Get its steps.
     *
     * @return HasMany<NodeRun, $this>
     */
    public function nodeRuns(): HasMany
    {
        return $this->hasMany(NodeRun::class);
    }

    /**
     * Get its public link.
     *
     * @return HasOne<RunShare, $this>
     */
    public function share(): HasOne
    {
        return $this->hasOne(RunShare::class);
    }

    /**
     * Get who started it.
     *
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /** Get how long it took, once it has finished. */
    public function durationMs(): ?int
    {
        return $this->started_at === null || $this->finished_at === null ? null : (int) $this->started_at->diffInMilliseconds($this->finished_at);
    }

    /** Determine whether a workflow ran. */
    public function isWorkflowRun(): bool
    {
        return $this->runnable_type === self::WORKFLOW_RUNNABLE;
    }

    /** Mark it started. */
    public function markRunning(): static
    {
        $this->forceFill(['status' => RunStatus::Running, 'started_at' => now()])->save();

        return $this;
    }

    /**
     * Mark it done, with its output.
     *
     * @param  ?array<string, mixed>  $output
     */
    public function markCompleted(?array $output = null): static
    {
        $this->forceFill(array_filter(['status' => RunStatus::Completed, 'output' => $output, 'finished_at' => now()], fn (mixed $value): bool => $value !== null))->save();

        event(new RunCompleted($this));

        return $this;
    }

    /** Mark it failed, with why. */
    public function markFailed(string $error): static
    {
        $this->forceFill(['status' => RunStatus::Failed, 'error' => $error, 'finished_at' => now()])->save();

        event(new RunFailed($this));

        return $this;
    }

    /** Get the credits charged for its steps. */
    public function creditsCharged(): int
    {
        return (int) CreditTransaction::query()
            ->where('source_type', (new NodeRun)->getMorphClass())
            ->whereIn('source_id', $this->nodeRuns()->select('id'))
            ->sum('credits');
    }

    /**
     * Keep the workflow runs.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function workflowRuns(Builder $query): void
    {
        $query->where('runnable_type', self::WORKFLOW_RUNNABLE);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'input' => 'array',
            'output' => 'array',
            'agent_context' => 'array',
            'breakpoints' => 'array',
            'step_through' => 'boolean',
            'loop_index' => 'integer',
            'credits_accrued' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
