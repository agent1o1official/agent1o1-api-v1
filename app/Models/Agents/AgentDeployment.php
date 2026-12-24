<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\DeploymentStatus;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelSetting;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A published agent answering customers on one channel account, within a monthly credit limit, falling back to a set message past it.
 *
 * @property DeploymentStatus $status
 * @property ?list<string> $places
 * @property ?int $monthly_credit_limit
 * @property int $idle_minutes
 * @property-read Workspace $workspace
 * @property-read Agent $agent
 * @property-read ChannelAccount $channelAccount
 * @property-read ?User $creator
 */
#[Fillable(['workspace_id', 'agent_id', 'channel_account_id', 'places', 'status', 'monthly_credit_limit', 'idle_minutes', 'fallback_message', 'created_by'])]
class AgentDeployment extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'active', 'idle_minutes' => 1440, 'places' => null];

    /** Determine whether it answers everywhere on its account not given to another agent. */
    public function isDefault(): bool
    {
        return $this->places === null || $this->places === [];
    }

    /** Get the credits its conversations used this month. */
    public function creditsThisMonth(): int
    {
        return (int) Turn::query()
            // Tasks its conversations handed to sub-agents are spent on its behalf too.
            ->where(fn (Builder $turns): Builder => $turns
                ->whereIn('session_id', $this->conversations()->select('runtime_session_id'))
                ->orWhereIn('session_id', Session::query()->whereIn('parent_session_id', $this->conversations()->select('runtime_session_id'))->select('id')))
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('credits');
    }

    /** Get the most credits it may spend a month: its own limit, else the channel's platform default. */
    public function creditLimit(): ?int
    {
        return $this->monthly_credit_limit ?? ChannelSetting::query()->where('kind', ChannelAccount::query()->whereKey($this->channel_account_id)->select('kind'))->first()?->default_monthly_credits;
    }

    /** Determine whether it has used up its monthly credits. */
    public function isOverLimit(): bool
    {
        $limit = $this->creditLimit();

        return $limit !== null && $this->creditsThisMonth() >= $limit;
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
     * Get the agent.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class)->withTrashed();
    }

    /**
     * Get the channel account it answers.
     *
     * @return BelongsTo<ChannelAccount, $this>
     */
    public function channelAccount(): BelongsTo
    {
        return $this->belongsTo(ChannelAccount::class);
    }

    /**
     * Get who set it up, whom handoffs go to while they can use Orb.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get its customer conversations.
     *
     * @return HasMany<AgentConversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(AgentConversation::class, 'deployment_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeploymentStatus::class,
            'monthly_credit_limit' => 'integer',
            'idle_minutes' => 'integer',
            'places' => 'array',
        ];
    }
}
