<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Actions\Runtime\CloseSessionWork;
use App\Models\Agents\AgentConversation;
use Illuminate\Support\Facades\DB;

/** Delete an agent conversation with its messages, settling what it still had open first. */
final readonly class DeleteAgentConversation
{
    /**
     * Create a new action instance.
     */
    public function __construct(private CloseSessionWork $closeWork) {}

    /**
     * Delete the conversation.
     */
    public function handle(AgentConversation $conversation): void
    {
        DB::transaction(function () use ($conversation): void {
            $session = $conversation->runtimeSession;

            if ($session !== null) {
                $this->closeWork->handle([$session->id], 'The conversation was deleted.');
                $session->delete();
            }

            $conversation->delete();
        });
    }
}
