<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\ConversationSource;
use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One conversation with an agent, on the version it started with (or the draft, for a test), answered by a runtime session.
 *
 * @property ConversationSource $source
 * @property ?AgentAutonomy $autonomy how freely the agent acts in this conversation, instead of its own setting
 * @property ?CarbonImmutable $last_message_at
 * @property ?CarbonImmutable $handed_off_at
 * @property bool $test_mode whether what the agent does here is only simulated, whatever the agent's own setting
 * @property ?CarbonImmutable $archived_at
 * @property ?CarbonImmutable $ended_at when the customer asked to start afresh; their next message begins a new conversation
 * @property-read Workspace $workspace
 * @property-read Agent $agent
 * @property-read ?AgentVersion $version
 * @property-read ?User $user
 * @property-read ?Session $runtimeSession
 * @property-read ?AgentDeployment $deployment
 * @property-read ?ChannelConversation $channelConversation
 */
#[Fillable(['workspace_id', 'agent_id', 'agent_version_id', 'user_id', 'runtime_session_id', 'deployment_id', 'channel_conversation_id', 'source', 'title', 'last_message_at', 'handed_off_at', 'handoff_task_id', 'autonomy', 'test_mode', 'archived_at', 'ended_at'])]
#[Table(name: 'agent_threads')]
class AgentConversation extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['test_mode' => false, 'archived_at' => null];

    /** Determine whether people besides one member read it on a channel: a group, a shared channel or a public page. */
    public function isReadByOthers(): bool
    {
        $channel = $this->loadMissing('channelConversation.account')->channelConversation;

        return $channel !== null && ! match ($channel->account->kind) {
            ChannelKind::WhatsApp, ChannelKind::Sms, ChannelKind::Email => true,
            ChannelKind::Telegram => ($channel->context['private'] ?? false) === true,
            ChannelKind::Slack => str_starts_with(Cast::string($channel->context['channel'] ?? ''), 'D'),
            default => false,
        };
    }

    /** Determine whether a person has taken it over from the agent. */
    public function isHandedOff(): bool
    {
        return $this->handed_off_at !== null;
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
     * Get the agent, even when it has since been deleted.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class)->withTrashed();
    }

    /**
     * Get the version it runs, or none for the draft.
     *
     * @return BelongsTo<AgentVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(AgentVersion::class, 'agent_version_id');
    }

    /**
     * Get the member it is with, when there is one.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the runtime session answering it.
     *
     * @return BelongsTo<Session, $this>
     */
    public function runtimeSession(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'runtime_session_id');
    }

    /**
     * Get the deployment a customer conversation came through.
     *
     * @return BelongsTo<AgentDeployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(AgentDeployment::class, 'deployment_id');
    }

    /**
     * Get the channel conversation answers go back to.
     *
     * @return BelongsTo<ChannelConversation, $this>
     */
    public function channelConversation(): BelongsTo
    {
        return $this->belongsTo(ChannelConversation::class, 'channel_conversation_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ConversationSource::class,
            'autonomy' => AgentAutonomy::class,
            'last_message_at' => 'datetime',
            'handed_off_at' => 'datetime',
            'test_mode' => 'boolean',
            'archived_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
