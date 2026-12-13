<?php

declare(strict_types=1);

namespace App\Events\Agents;

use App\Models\Agents\AgentConversation;
use Illuminate\Foundation\Events\Dispatchable;

/** A customer wrote while a person, not the agent, has their conversation. */
final readonly class CustomerWroteDuringHandoff
{
    use Dispatchable;

    public function __construct(
        public AgentConversation $conversation,
        public string $text,
    ) {}
}
