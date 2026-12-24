<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Message;
use App\Models\Runtime\Turn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Show an agent session to a public API caller: where its answer is, and what both sides said.
 *
 * @mixin AgentConversation
 */
final class PublicAgentSessionResource extends JsonResource
{
    private const int MESSAGES = 200;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $turn = $this->runtimeSession?->turns()->latest()->latest('id')->first();

        return [
            'id' => $this->id,
            'agent_id' => $this->agent_id,
            'status' => match ($turn?->status) {
                TurnStatus::Waiting, TurnStatus::Queued, TurnStatus::Running => 'answering',
                TurnStatus::AwaitingApproval => 'awaiting_approval',
                TurnStatus::Failed => 'failed',
                default => 'idle',
            },
            'error' => $turn?->status === TurnStatus::Failed ? $turn->error : null,
            'messages' => $this->publicMessages($turn),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Get the latest messages in order, leaving out the runtime's own notes.
     *
     * @return list<array<string, mixed>>
     */
    private function publicMessages(?Turn $latest): array
    {
        $messages = $this->runtimeSession?->messages()->whereIn('role', [MessageRole::User, MessageRole::Assistant])->latest()->latest('id')->limit(self::MESSAGES)->get()->reverse();

        return array_values($messages?->map(fn (Message $message): array => self::message($message, $latest?->status === TurnStatus::AwaitingApproval && $latest->reply_message_id === $message->id))->all() ?? []);
    }

    /**
     * Get one message as the public API shows it.
     *
     * @return array{id: string, role: string, content: string, awaiting_approval: bool, created_at: mixed}
     */
    public static function message(Message $message, bool $awaitingApproval = false): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role->value,
            'content' => $message->content,
            'awaiting_approval' => $awaitingApproval,
            'created_at' => $message->created_at,
        ];
    }
}
