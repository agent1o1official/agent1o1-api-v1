<?php

declare(strict_types=1);

namespace App\Events\Agents;

use App\Models\Agents\AgentConversation;
use Illuminate\Foundation\Events\Dispatchable;

/** A deployed agent handed a customer conversation to a person. */
final readonly class HandedOff
{
    use Dispatchable;

    public function __construct(
        public AgentConversation $conversation,
        public string $reason,
        public string $summary,
    ) {}
}
