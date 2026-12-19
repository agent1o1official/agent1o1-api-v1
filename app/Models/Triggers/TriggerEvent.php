<?php

declare(strict_types=1);

namespace App\Models\Triggers;

use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Models\Runs\Run;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One event that arrived for a trigger, stored before any work happens.
 *
 * Its status is the record of what became of it; its delivery id, unique per
 * trigger, stops a redelivery from running twice.
 *
 * @property TriggerType $source
 * @property TriggerEventStatus $status
 * @property ?array<string, mixed> $payload
 * @property ?array<string, string> $headers
 * @property ?CarbonImmutable $processed_at
 * @property-read Trigger $trigger
 */
#[Fillable(['trigger_id', 'source', 'status', 'run_id', 'payload', 'payload_snippet', 'headers', 'error', 'delivery_id', 'processed_at'])]
class TriggerEvent extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'queued',
        'attempts' => 0,
        'duplicate_count' => 0,
    ];

    /**
     * Get the trigger.
     *
     * @return BelongsTo<Trigger, $this>
     */
    public function trigger(): BelongsTo
    {
        return $this->belongsTo(Trigger::class);
    }

    /**
     * Get the run it started.
     *
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** Claim a queued event for one worker; false when it isn't queued or another worker won. */
    public function claim(): bool
    {
        $claimed = self::query()->whereKey($this->id)->where('status', TriggerEventStatus::Queued)->update(['status' => TriggerEventStatus::Running, 'updated_at' => now()]) === 1;

        if ($claimed) {
            $this->status = TriggerEventStatus::Running;
        }

        return $claimed;
    }

    /** Put it back to queued so it can be claimed again. */
    public function requeue(): void
    {
        $this->update(['status' => TriggerEventStatus::Queued]);
    }

    /** Record that it started a run. */
    public function markFired(string $runId): void
    {
        $this->update(['status' => TriggerEventStatus::Fired, 'run_id' => $runId, 'processed_at' => now()]);
    }

    /** Record an outcome other than fired, with the reason. */
    public function finish(TriggerEventStatus $status, ?string $error = null): void
    {
        $this->update(['status' => $status, 'error' => $error, 'processed_at' => now()]);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => TriggerType::class,
            'status' => TriggerEventStatus::class,
            'payload' => 'array',
            'headers' => 'array',
            'attempts' => 'integer',
            'duplicate_count' => 'integer',
            'processed_at' => 'datetime',
        ];
    }
}
