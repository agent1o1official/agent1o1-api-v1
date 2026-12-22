<?php

declare(strict_types=1);

namespace App\Models\Triggers;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Triggers\TriggerPreset;
use App\Enums\Triggers\SubscriptionStatus;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Enums\Triggers\TriggerType;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Auth\Timezones;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\TriggerTargets;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use Override;
use Throwable;

/**
 * Something that starts a workflow or an agent on its own: a webhook URL, a schedule, a poll, or "Run now".
 *
 * A workflow's trigger is usually owned by a trigger node on its canvas
 * (trigger_node_key); one without was made through the API. Enough failed or
 * dropped events in a row switch it off.
 *
 * @property TriggerType $type
 * @property ?array<string, mixed> $config
 * @property ?string $signing_secret
 * @property ?array<string, mixed> $poll_cursor
 * @property ?TriggerDisabledReason $disabled_reason
 * @property ?CarbonImmutable $last_run_at
 * @property ?CarbonImmutable $next_run_at
 * @property ?CarbonImmutable $next_poll_at
 * @property-read Workspace $workspace
 * @property-read ?User $creator
 * @property-read ?TriggerSubscription $subscription
 */
#[Fillable(['workspace_id', 'target_type', 'target_id', 'type', 'preset_key', 'config', 'is_active', 'credential_id', 'created_by', 'trigger_node_key'])]
#[Hidden(['signing_secret'])]
class Trigger extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'is_active' => true,
        'consecutive_failure_count' => 0,
        'consecutive_skip_count' => 0,
    ];

    /** The settings that say what a polling trigger reads. */
    private const array SOURCE_KEYS = ['url', 'method', 'items_path', 'id_path', 'cursor_path', 'cursor_param', 'node_type', 'node_config'];

    /** Keep a schedule's next run current when its settings, type or on/off state change; other types have none. */
    #[Override]
    protected static function booted(): void
    {
        static::saving(function (self $trigger): void {
            // What is already at a new source is not new, so the next poll takes a fresh baseline.
            if ($trigger->exists && $trigger->type === TriggerType::Polling && $trigger->poll_cursor !== null && $trigger->readsElsewhere()) {
                $trigger->poll_cursor = ['rebaseline' => true];
            }

            if ($trigger->type !== TriggerType::Schedule) {
                $trigger->next_run_at = null;

                return;
            }

            $switchedOn = $trigger->isDirty('is_active') && $trigger->is_active;

            if ($trigger->next_run_at === null || $trigger->isDirty(['config', 'type']) || $switchedOn) {
                $trigger->next_run_at = $trigger->nextRun(now(), allowCurrentMinute: true);
            }
        });

        static::saved(function (self $trigger): void {
            $changed = $trigger->wasRecentlyCreated || $trigger->wasChanged(['is_active', 'config', 'credential_id', 'type']);

            if ($changed && ($trigger->type === TriggerType::Polling || $trigger->wasChanged('type')) && resolve(PushSources::class)->anyEnabled()) {
                dispatch(new SyncTriggerSubscriptionJob($trigger->id))->afterCommit();
            }
        });
    }

    /** Determine whether unsaved changes make it read a different source, or an app reader a different account. */
    public function readsElsewhere(): bool
    {
        $before = $this->getOriginal('config');
        $keys = array_flip(self::SOURCE_KEYS);

        return array_intersect_key(is_array($before) ? $before : [], $keys) != array_intersect_key($this->config ?? [], $keys)
            || (isset($this->config['node_type']) && $this->isDirty('credential_id'));
    }

    /**
     * Determine whether new settings move a one-time run to another moment still to come.
     *
     * @param  array<string, mixed>  $config
     */
    public function isRescheduledBy(array $config): bool
    {
        $at = $config['run_once_at'] ?? null;

        return $at !== ($this->config['run_once_at'] ?? null) && self::nextRunFor($config, now(), allowCurrentMinute: true, defaultTimezone: $this->workspace->timezone ?? Timezones::DEFAULT) instanceof CarbonImmutable && is_string($at) && $at !== '';
    }

    /**
     * Get when a schedule's settings are next due at or after a moment, in UTC, or null for none.
     *
     * A cron or date without a timezone of its own is read in the default one.
     * Counting the current minute lets a schedule made at 09:00 for "0 9 * * *" fire now.
     *
     * @param  array<string, mixed>  $config
     */
    public static function nextRunFor(array $config, CarbonInterface $from, bool $allowCurrentMinute = false, string $defaultTimezone = Timezones::DEFAULT): ?CarbonImmutable
    {
        $timezone = Timezones::resolve($config['timezone'] ?? null, $defaultTimezone);
        $floor = CarbonImmutable::instance($from)->utc()->startOfMinute();

        if (is_string($config['run_once_at'] ?? null) && $config['run_once_at'] !== '') {
            try {
                $slot = CarbonImmutable::parse($config['run_once_at'], $timezone)->utc()->startOfMinute();
            } catch (Throwable) {
                return null;
            }

            return ($allowCurrentMinute ? $slot->gte($floor) : $slot->gt($floor)) ? $slot : null;
        }

        $cron = $config['cron'] ?? null;

        if (! is_string($cron) || ! CronExpression::isValidExpression($cron)) {
            return null;
        }

        return CarbonImmutable::instance(new CronExpression($cron)->getNextRunDate($from->toDateTimeImmutable(), 0, $allowCurrentMinute, $timezone))->utc()->startOfMinute();
    }

    /** Get when this schedule is next due at or after a moment, reading it in the workspace's timezone. */
    public function nextRun(CarbonInterface $from, bool $allowCurrentMinute = false): ?CarbonImmutable
    {
        return self::nextRunFor($this->config ?? [], $from, $allowCurrentMinute, $this->workspace->timezone ?? Timezones::DEFAULT);
    }

    /** Determine whether it is one of a workspace's shared triggers, not one a member's own task runs on. */
    public function isSharedIn(Workspace $workspace): bool
    {
        return $this->workspace_id === $workspace->id && in_array($this->target_type, resolve(TriggerTargets::class)->types(), true);
    }

    /** Determine whether it is a schedule that runs once, then switches itself off. */
    public function isOneTimeSchedule(): bool
    {
        return $this->type === TriggerType::Schedule && is_string($this->config['run_once_at'] ?? null) && $this->config['run_once_at'] !== '';
    }

    /** Get the minutes between polls: its own interval, the app reader's default, or the platform's, never below the minimum or its plan's. */
    public function pollIntervalMinutes(): int
    {
        $own = $this->config['poll_interval_minutes'] ?? null;
        $nodeType = $this->config['node_type'] ?? null;
        $node = is_string($nodeType) && resolve(NodeRegistry::class)->has($nodeType) ? resolve(NodeRegistry::class)->resolve($nodeType) : null;
        $default = $node instanceof SupportsTriggerMode ? $node->triggerPollMinutes() : config()->integer('triggers.poll_every_minutes');

        $interval = max(
            config()->integer('triggers.min_poll_interval_minutes'),
            is_numeric($own) ? (int) $own : $default,
            Cast::int($this->workspace->currentPlan()?->limits['min_poll_interval_minutes'] ?? 1),
        );

        return $this->hasWorkingPush() ? max($interval, config()->integer('triggers.push_reconcile_poll_minutes')) : $interval;
    }

    /** Get when the next poll is due: one interval, longer for a quiet trigger, spread by up to a tenth so polls set up together don't land together. */
    public function nextPollTime(int $idlePolls = 0): CarbonImmutable
    {
        $seconds = $this->pollIntervalMinutes() * 60 * $this->backoffMultiplier($idlePolls);

        return now()->addSeconds($seconds + random_int(0, intdiv($seconds, 10)));
    }

    /** Get how many intervals a quiet trigger waits: one more for every few empty polls, up to the cap. */
    public function backoffMultiplier(int $idlePolls): int
    {
        if (! config()->boolean('triggers.adaptive_poll.enabled') || $this->hasWorkingPush()) {
            return 1;
        }

        $perStep = max(1, config()->integer('triggers.adaptive_poll.after_empty_polls'));

        return min(max(1, config()->integer('triggers.adaptive_poll.max_multiplier')), 1 + intdiv(max(0, $idlePolls), $perStep));
    }

    /** Determine whether its instant delivery is working, so it only polls to catch what push missed. */
    public function hasWorkingPush(): bool
    {
        return $this->subscription?->status === SubscriptionStatus::Active;
    }

    /** Make a fresh webhook URL token. */
    public static function generateToken(): string
    {
        return Str::random(64);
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

    /** Determine if the workspace may not run anything, because it is suspended or has been deleted. */
    public function workspaceIsClosed(): bool
    {
        $workspace = $this->getRelationValue('workspace');

        return ! $workspace instanceof Workspace || $workspace->isSuspended();
    }

    /**
     * Get the workflow or agent it starts.
     *
     * @return MorphTo<Model, $this>
     */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get its instant delivery, when it has one.
     *
     * @return HasOne<TriggerSubscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(TriggerSubscription::class);
    }

    /**
     * Get the connected account a polling trigger reads with.
     *
     * @return BelongsTo<ConnectorCredential, $this>
     */
    public function credential(): BelongsTo
    {
        return $this->belongsTo(ConnectorCredential::class, 'credential_id');
    }

    /**
     * Get who set it up.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get everything that arrived for it.
     *
     * @return HasMany<TriggerEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(TriggerEvent::class);
    }

    /** Get the preset it was made from, as its catalogue entry. */
    public function preset(): ?TriggerPreset
    {
        return $this->preset_key === null ? null : TriggerPreset::find($this->preset_key);
    }

    /** Get who its runs act as: its creator while still a member, otherwise the workspace owner. */
    public function actingUser(): ?User
    {
        $creator = $this->creator;

        if ($creator instanceof User && $this->workspace->isMember($creator)) {
            return $creator;
        }

        return $this->workspace->owner;
    }

    /** Get how many events in a minute switch it off: its own limit within 10 to 10,000, or the default. */
    public function stormLimit(): int
    {
        $configured = $this->config['storm_limit'] ?? null;

        return is_numeric($configured) ? max(10, min(10000, (int) $configured)) : config()->integer('triggers.storm.max_events_per_minute');
    }

    /** Get how many failures in a row switch it off: its own limit within the allowed range, or the default. */
    public function maxFailures(): int
    {
        [$min, $max] = config()->array('triggers.max_failures_range');
        $configured = $this->config['max_failures'] ?? null;

        return is_numeric($configured) ? max(Cast::int($min), min(Cast::int($max), (int) $configured)) : config()->integer('triggers.failures_before_disable');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TriggerType::class,
            'config' => 'array',
            'signing_secret' => 'encrypted',
            'is_active' => 'boolean',
            'disabled_reason' => TriggerDisabledReason::class,
            'poll_cursor' => 'array',
            'consecutive_failure_count' => 'integer',
            'consecutive_skip_count' => 'integer',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
            'next_poll_at' => 'datetime',
        ];
    }
}
