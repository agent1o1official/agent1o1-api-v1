<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Models\Channels\ChannelAccount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The agent members picked to answer in one place of a channel account, such as one Slack channel, instead of the one deployed on it.
 *
 * @property-read Agent $agent
 */
#[Fillable(['channel_account_id', 'place', 'agent_id', 'chosen_by'])]
class AgentPlaceChoice extends Model
{
    use HasUuids;

    /**
     * Get the account.
     *
     * @return BelongsTo<ChannelAccount, $this>
     */
    public function channelAccount(): BelongsTo
    {
        return $this->belongsTo(ChannelAccount::class);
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
}
