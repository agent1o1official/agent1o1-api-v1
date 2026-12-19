<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Ai\Agents\Runtime\RecapAgent;
use App\Data\Ai\AiCallRequest;
use App\Enums\Runtime\MessageRole;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\Calls\AiCalls;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\AgentResponse;

/**
 * Keep a long session inside the model's window: past a message count or a share of the window, everything but the recent tail is summarized into a recap.
 *
 * The originals stay (marked compacted_into_id) for the member to read; only
 * the model stops being sent them. The summary is charged with the turn.
 */
final readonly class Compactor
{
    public function __construct(private AiCalls $calls) {}

    /** Determine whether the session has grown past what the model should be sent. */
    public function needsCompaction(Session $session, string $model): bool
    {
        $live = $this->live($session);

        if ($live->count() <= config()->integer('runtime.context.keep_recent_messages')) {
            return false;
        }

        $window = ModelCatalog::query()->where('slug', $model)->first()?->contextWindow() ?? config()->integer('runtime.context.default_window_tokens');

        return $live->count() > config()->integer('runtime.context.compact_after_messages')
            || ContextBudget::estimate($live->implode('content', "\n")) > $window * config()->float('runtime.context.compact_at_ratio');
    }

    /** Fold everything but the recent tail into a recap, getting it, or null when nothing is old enough. */
    public function compact(Session $session, Turn $turn, string $model, string $reason): ?Message
    {
        $older = $this->older($this->live($session));

        if ($older->isEmpty()) {
            return null;
        }

        $previous = $this->latestRecap($session);
        $transcript = ($previous !== null ? "Summary of what came before:\n{$previous}\n\n" : '')."Conversation to summarize:\n"
            .$older->map(fn (Message $message): string => ($message->role === MessageRole::User ? 'Person' : 'Assistant').': '.trim($message->content))->implode("\n\n");

        $outcome = $this->calls->run(
            new AiCallRequest($session->workspace, 'runtime_recap', userId: $session->user_id, model: $model, chargedFor: $turn, reason: "{$reason} conversation summary"),
            fn (array $providers): AgentResponse => new RecapAgent()->prompt($transcript, provider: $providers),
        );

        return DB::transaction(function () use ($session, $older, $outcome): Message {
            $recap = $session->messages()->create(['role' => MessageRole::Recap, 'content' => trim($outcome->result->text)]);
            Message::query()->whereKey($older->modelKeys())->update(['compacted_into_id' => $recap->id]);

            return $recap;
        });
    }

    /** Get the latest recap's text, for the instructions. */
    public function latestRecap(Session $session): ?string
    {
        $recap = $session->messages()->where('role', MessageRole::Recap)->latest()->latest('id')->value('content');

        return is_string($recap) ? $recap : null;
    }

    /**
     * Get the messages still sent to the model, oldest first.
     *
     * @return Collection<int, Message>
     */
    private function live(Session $session): Collection
    {
        return $session->messages()->current()->whereIn('role', [MessageRole::User, MessageRole::Assistant, MessageRole::Decision])->whereNull('compacted_into_id')->oldest()->oldest('id')->get();
    }

    /**
     * Get all but the kept tail, the tail starting on a member's message.
     *
     * @param  Collection<int, Message>  $live
     *
     * @return Collection<int, Message>
     */
    private function older(Collection $live): Collection
    {
        $cut = max(0, $live->count() - config()->integer('runtime.context.keep_recent_messages'));

        while ($cut > 0 && $live->get($cut)?->role !== MessageRole::User) {
            $cut--;
        }

        return $live->take($cut)->values();
    }
}
