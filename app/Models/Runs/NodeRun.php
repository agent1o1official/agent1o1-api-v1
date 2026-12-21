<?php

declare(strict_types=1);

namespace App\Models\Runs;

use App\Enums\Runs\NodeRunStatus;
use App\Events\Runs\NodeRunFinished;
use App\Events\Runs\NodeRunStateChanged;
use App\Models\Billing\CreditTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;
use Override;

/**
 * One step of a run: the node that ran, its input, output and usage, its attempts, and its charge.
 *
 * A step is charged once, when it first finishes.
 *
 * @property NodeRunStatus $status
 * @property ?array<string, mixed> $input
 * @property ?array<string, mixed> $output
 * @property ?array<string, mixed> $usage
 * @property ?array<string, mixed> $state
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property ?CarbonImmutable $callback_expires_at
 * @property-read Run $run
 * @property-read ?CreditTransaction $creditTransaction
 */
#[Fillable(['run_id', 'key', 'type', 'status', 'input', 'output', 'error', 'usage', 'attempt', 'max_attempts', 'retry_delay_seconds', 'started_at', 'finished_at', 'callback_token', 'callback_expires_at', 'state', 'pending_advance', 'carried_over'])]
class NodeRun extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'pending',
        'attempt' => 1,
        'max_attempts' => 1,
        'retry_delay_seconds' => 0,
        'pending_advance' => false,
        'carried_over' => false,
    ];

    /** Tell live screens about each step and each change of status, and settle a step's charge when it first finishes. */
    #[Override]
    protected static function booted(): void
    {
        static::created(function (self $nodeRun): void {
            event(new NodeRunStateChanged($nodeRun));
        });

        static::updated(function (self $nodeRun): void {
            if ($nodeRun->wasChanged('status')) {
                event(new NodeRunStateChanged($nodeRun));
            }

            if ($nodeRun->wasChanged('finished_at') && $nodeRun->getOriginal('finished_at') === null && $nodeRun->finished_at !== null) {
                event(new NodeRunFinished($nodeRun));
            }
        });
    }

    /**
     * Move the step on only when it is in one of the given statuses; false when another worker moved it first.
     *
     * One that settles is marked as still owing what follows it in the same write, so the run can't end in between.
     *
     * @param  list<NodeRunStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    public function transitionFrom(array $from, array $attributes): bool
    {
        if (in_array($attributes['status'] ?? null, [NodeRunStatus::Completed, NodeRunStatus::Failed], true)) {
            $attributes['pending_advance'] = true;
        }

        $moved = DB::transaction(function () use ($from, $attributes): bool {
            $current = self::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if ($current === null || ! in_array($current->status, $from, true)) {
                return false;
            }

            $this->forceFill($attributes)->save();

            return true;
        });

        if (! $moved) {
            $this->refresh();
        }

        return $moved;
    }

    /**
     * Get the run.
     *
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /**
     * Get the runs it started, such as a loop's iterations.
     *
     * @return HasMany<Run, $this>
     */
    public function childRuns(): HasMany
    {
        return $this->hasMany(Run::class, 'parent_node_id');
    }

    /**
     * Get its charge.
     *
     * @return MorphOne<CreditTransaction, $this>
     */
    public function creditTransaction(): MorphOne
    {
        return $this->morphOne(CreditTransaction::class, 'source');
    }

    /** Get how long it took, once it has finished. */
    public function durationMs(): ?int
    {
        return $this->started_at === null || $this->finished_at === null ? null : (int) $this->started_at->diffInMilliseconds($this->finished_at);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => NodeRunStatus::class,
            'input' => 'array',
            'output' => 'array',
            'usage' => 'array',
            'state' => 'array',
            'attempt' => 'integer',
            'max_attempts' => 'integer',
            'retry_delay_seconds' => 'integer',
            'pending_advance' => 'boolean',
            'carried_over' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'callback_expires_at' => 'datetime',
        ];
    }
}
