<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Events\Agents\HandedOff;
use App\Models\Agents\AgentConversation;

/** Hand a customer conversation from its agent to a person; the agent stops answering it until it is handed back. */
final readonly class HandOff
{
    /** Hand it off, getting whether it was newly handed off. */
    public function handle(AgentConversation $conversation, string $reason, string $summary): bool
    {
        $claimed = AgentConversation::query()->whereKey($conversation->id)->whereNull('handed_off_at')->update(['handed_off_at' => now(), 'updated_at' => now()]) === 1;

        if ($claimed) {
            event(new HandedOff($conversation->refresh(), $reason, $summary));
        }

        return $claimed;
    }

    /** Give the conversation back to its agent, which answers the customer's next message. */
    public function handBack(AgentConversation $conversation): void
    {
        $conversation->update(['handed_off_at' => null]);
    }
}
