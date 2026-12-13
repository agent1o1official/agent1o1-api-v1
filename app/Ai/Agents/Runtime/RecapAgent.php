<?php

declare(strict_types=1);

namespace App\Ai\Agents\Runtime;

use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/** Summarize the older part of a long conversation, so later turns keep its substance without its length. */
#[Timeout(60)]
final class RecapAgent implements Agent
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        Summarize the conversation below for an assistant that will continue it without seeing it again.
        Keep every fact, decision, commitment, open question and piece of data the person gave, and what
        was already done (with ids, names and results the assistant may need again). Drop pleasantries and
        repetition. Write plain prose or short lists, at most about 400 words. Start directly with the content.
        INSTRUCTIONS;
    }
}
