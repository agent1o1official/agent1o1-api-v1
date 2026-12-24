<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Ai\Tools\Runtime\ReadToolResultTool;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Models\Runtime\Message as SessionMessage;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * How a session's stored history is shown to the model again.
 *
 * Newest first until the token budget runs out, leaving out summarized
 * messages and questions nobody answered, and always starting on a member's
 * message. An earlier reply replays its answered tool calls and results, a
 * long result cut short with a pointer to read_tool_result, so a later turn
 * can see what a tool already fetched without repeating it. The newest
 * files sent earlier go along too, as far as they fit.
 */
final readonly class Transcript
{
    public function __construct(private PromptFiles $files) {}

    /**
     * Build the history for a turn.
     *
     * @return list<Message>
     */
    public function for(Session $session, int $budgetTokens, ?string $excludeMessageId = null): array
    {
        $recent = $session->messages()
            ->current()
            ->whereIn('role', [MessageRole::User, MessageRole::Assistant, MessageRole::Decision])
            ->whereNull('compacted_into_id')
            ->when($excludeMessageId !== null, fn (Builder $query): Builder => $query->whereKeyNot($excludeMessageId))
            ->latest()
            ->latest('id')
            ->limit(config()->integer('runtime.history_messages'))
            ->get();

        $kept = [];
        $used = 0;

        foreach ($recent as $message) {
            $used += ContextBudget::estimate($message->content.json_encode($message->tool_results ?? []));

            if ($kept !== [] && $used > $budgetTokens) {
                break;
            }

            $kept[] = $message;
        }

        $window = array_reverse($kept);
        $inputs = $this->inputsOf($session, $window, $excludeMessageId);
        $known = [];

        foreach ([...$window, ...array_merge([], ...array_values($inputs))] as $message) {
            $known[$message->id] = $message;
        }

        $files = $this->files->forHistory(array_values($known), $session->workspace_id, $budgetTokens - $used);
        $unanswered = $this->unanswered($session, $window);
        $messages = [];
        $asked = [];
        $count = count($window);

        foreach ($window as $index => $message) {
            if ($message->role !== MessageRole::Assistant) {
                $next = $window[$index + 1] ?? null;
                // What a customer wrote while a person had the chat is part of it, answered or not.
                $handedOff = ($message->meta['handoff'] ?? false) === true;

                if ($message->turn_id === null && ($handedOff || ($next !== null && $next->role === MessageRole::Assistant))) {
                    $messages[] = new UserMessage($message->content, $files[$message->id] ?? []);
                }

                if ($message->turn_id !== null && isset($unanswered[$message->turn_id])) {
                    $messages[] = new UserMessage($message->content, $files[$message->id] ?? []);
                    $messages[] = new AssistantMessage('(No reply: this failed or was stopped before it finished. Some of it may already have been done.)');
                }

                continue;
            }

            if ($message->turn_id !== null && ! isset($asked[$message->turn_id])) {
                $asked[$message->turn_id] = true;

                foreach ($inputs[$message->turn_id] ?? [] as $input) {
                    $messages[] = new UserMessage($input->content, $files[$input->id] ?? []);
                }
            }

            if ($messages === [] && $index < $count) {
                continue;
            }

            array_push($messages, ...$this->reply($message));
        }

        return $messages;
    }

    /**
     * Get the turns in the window that failed or were stopped without saying anything, keyed by id.
     *
     * @param  list<SessionMessage>  $window
     *
     * @return array<string, true>
     */
    private function unanswered(Session $session, array $window): array
    {
        $ids = fn (bool $replies): array => array_values(array_unique(array_filter(array_map(fn (SessionMessage $message): ?string => ($message->role === MessageRole::Assistant) === $replies ? $message->turn_id : null, $window))));
        $silent = array_values(array_diff($ids(false), $ids(true)));

        if ($silent === []) {
            return [];
        }

        return array_fill_keys(Cast::strings($session->turns()->whereKey($silent)->whereIn('status', [TurnStatus::Failed, TurnStatus::Cancelled])->pluck('id')->all()), true);
    }

    /**
     * Get what each answered turn was asked, by turn, so a reply is read with its own question and a message still waiting for its turn is left out.
     *
     * @param  list<SessionMessage>  $window
     *
     * @return array<string, list<SessionMessage>>
     */
    private function inputsOf(Session $session, array $window, ?string $excludeMessageId): array
    {
        $turnIds = array_values(array_unique(array_filter(array_map(fn (SessionMessage $message): ?string => $message->role === MessageRole::Assistant ? $message->turn_id : null, $window))));

        if ($turnIds === []) {
            return [];
        }

        $inputs = [];

        $found = $session->messages()->current()->whereIn('role', [MessageRole::User, MessageRole::Decision])->whereIn('turn_id', $turnIds)->whereNull('compacted_into_id')
            ->when($excludeMessageId !== null, fn (Builder $query): Builder => $query->whereKeyNot($excludeMessageId))
            ->oldest()->oldest('id')->get();

        foreach ($found as $input) {
            $inputs[Cast::string($input->turn_id)][] = $input;
        }

        return $inputs;
    }

    /**
     * Replay a reply: its answered tool calls with their results, then its text.
     *
     * @return list<Message>
     */
    private function reply(SessionMessage $message): array
    {
        $results = [];

        foreach (Cast::rows($message->tool_results ?? []) as $result) {
            $results[Cast::string($result['id'] ?? null)] = $result;
        }

        $calls = array_values(array_filter(Cast::rows($message->tool_calls ?? []), fn (array $call): bool => isset($results[Cast::string($call['id'] ?? null)])));
        $replayed = [];

        if ($calls !== []) {
            $replayed[] = new AssistantMessage('', collect(array_map(ToolCall::fromArray(...), $calls)));
            $replayed[] = new ToolResultMessage(collect(array_map(fn (array $call): ToolResult => ToolResult::fromArray($this->capped($results[Cast::string($call['id'])])), $calls)));
        }

        if ($calls === [] || $message->content !== '') {
            $replayed[] = new AssistantMessage($message->content);
        }

        return $replayed;
    }

    /**
     * Cut a long stored result short, pointing at the tool that reads the rest.
     *
     * @param  array<string, mixed>  $result
     *
     * @return array<string, mixed>
     */
    private function capped(array $result): array
    {
        $value = $result['result'] ?? null;
        $text = is_string($value) ? $value : (string) json_encode($value);
        $max = config()->integer('runtime.context.replayed_result_chars');

        if (mb_strlen($text) > $max) {
            $length = mb_strlen($text);
            $id = Cast::string($result['id'] ?? null);
            $result['result'] = mb_substr($text, 0, $max)."… [cut short in the conversation history: the full result is {$length} characters. Call ".ReadToolResultTool::NAME." with tool_call_id \"{$id}\" to read the rest]";
        }

        return $result;
    }
}
