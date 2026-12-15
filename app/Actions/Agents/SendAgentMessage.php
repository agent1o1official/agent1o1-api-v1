<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnLoop;
use RuntimeException;

/** Send a message into an agent conversation and get the turn answering it; a turn made for a run settles that run. */
final readonly class SendAgentMessage
{
    public function __construct(private TurnLoop $loop) {}

    /**
     * Send it, with the files that came with it.
     *
     * @param  list<string>  $attachments  artifact ids
     *
     * @throws InsufficientCredits
     */
    public function handle(AgentConversation $conversation, string $text, ?string $runId = null, array $attachments = []): Turn
    {
        $session = $conversation->runtimeSession;

        if (! $session instanceof Session) {
            throw new RuntimeException('The conversation has no session.');
        }

        $turn = $this->loop->send($session, $text, $runId, $attachments);
        $conversation->forceFill(['last_message_at' => now(), 'title' => $conversation->title ?? $session->refresh()->title])->save();

        return $turn;
    }
}
