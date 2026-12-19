<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Models\Triggers\Trigger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * When an agent reviews its own conversations: on or off, on a schedule, once enough new conversations came in since the last review.
 *
 * @property bool $enabled
 * @property string $cron
 * @property int $min_conversations
 * @property bool $auto_apply whether confident improvements backed by members' own chats are applied without review
 * @property bool $notify_on_skip
 * @property ?CarbonImmutable $reviewed_until
 * @property ?CarbonImmutable $next_run_at
 * @property-read Agent $agent
 */
#[Fillable(['agent_id', 'enabled', 'cron', 'min_conversations', 'extra_instructions', 'auto_apply', 'notify_on_skip', 'reviewed_until', 'next_run_at'])]
#[Table(name: 'agent_reflection_settings')]
class AgentReflectionSettings extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['enabled' => false, 'cron' => '0 22 * * *', 'min_conversations' => 5, 'auto_apply' => false, 'notify_on_skip' => false];

    /** Keep the next review time current: from the schedule while on, none while off. */
    #[Override]
    protected static function booted(): void
    {
        static::saving(function (self $settings): void {
            if (! $settings->enabled) {
                $settings->next_run_at = null;

                return;
            }

            if ($settings->next_run_at === null || $settings->isDirty(['cron', 'enabled'])) {
                $settings->next_run_at = Trigger::nextRunFor(['cron' => $settings->cron], now());
            }
        });
    }

    /**
     * Get the agent.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'min_conversations' => 'integer',
            'auto_apply' => 'boolean',
            'notify_on_skip' => 'boolean',
            'reviewed_until' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }
}
