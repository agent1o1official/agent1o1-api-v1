<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Exceptions\Agents\MessageNotReplaceable;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\AgentConversation;
use App\Models\Artifacts\Artifact;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Send a message into an agent conversation and get the turn answering it; a turn made for a run settles that run, and a message can take an earlier one's place. */
final readonly class SendAgentMessage
{
    public function __construct(private TurnLoop $loop, private CreditGate $credits) {}

    /**
     * Send it, with the files that came with it.
     *
     * @param  list<string>  $attachments  artifact ids
     * @param  ?string  $skillId  a skill picked for this message
     * @param  ?string  $replacing  an earlier message this one edits or retries; it and everything after it leave the conversation
     *
     * @throws InsufficientCredits
     * @throws MessageNotReplaceable
     */
    public function handle(AgentConversation $conversation, string $text, ?string $runId = null, array $attachments = [], ?string $skillId = null, ?string $replacing = null): Turn
    {
        $session = $conversation->runtimeSession;

        if (! $session instanceof Session) {
            throw new RuntimeException('The conversation has no session.');
        }

        $names = $attachments === [] ? '' : Artifact::query()->whereKey($attachments)->where('workspace_id', $session->workspace_id)->pluck('filename')->implode(', ');
        $text = trim($text.($names === '' || str_contains($text, '(Files attached: ') ? '' : "\n\n(Files attached: {$names})"));

        $this->credits->assertCanSpend($session->workspace, countHolds: false);

        // A customer isn't the one deciding, so their next message waits instead of dropping what the team was asked.
        $send = fn (): Turn => $this->loop->send($session, $text, $runId, $attachments, $skillId === null ? null : ['skill_id' => $skillId], keepsPaused: $conversation->deployment_id !== null);

        // The loop's session lock only holds if it commits inside it, so no transaction wraps a plain send.
        $turn = $replacing === null ? $send() : DB::transaction(function () use ($session, $replacing, $send): Turn {
            $this->replace($session, $replacing);

            return $send();
        });

        $conversation->forceFill(['last_message_at' => now(), 'title' => $conversation->title ?? $session->refresh()->title])->save();

        return $turn;
    }

    /**
     * Take a message and what followed it out of the conversation, keeping the record.
     *
     * @throws MessageNotReplaceable
     */
    private function replace(Session $session, string $messageId): void
    {
        $message = $session->messages()->current()->where('role', MessageRole::User)->find($messageId) ?? throw new MessageNotReplaceable('That message isn\'t in this conversation any more.');

        if ($message->compacted_into_id !== null) {
            throw new MessageNotReplaceable('That message is too far back to change. Send a new one instead.');
        }

        if ($session->inFlightTurn() instanceof Turn || $session->turns()->where('status', TurnStatus::Waiting)->exists()) {
            throw new MessageNotReplaceable('The agent is still answering. Wait for it or stop it first.');
        }

        $session->messages()->current()
            ->where(fn (Builder $query): Builder => $query->where('created_at', '>', $message->created_at)->orWhere(fn (Builder $query): Builder => $query->where('created_at', $message->created_at)->where('id', '>=', $message->id)))
            ->update(['replaced_at' => now()]);
    }
}
