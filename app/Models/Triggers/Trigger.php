<?php

declare(strict_types=1);

namespace App\Models\Triggers;

use App\Data\Triggers\TriggerPreset;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Enums\Triggers\TriggerType;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use Override;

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

        if ($creator instanceof User && $this->workspace->roleOf($creator) !== null) {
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
