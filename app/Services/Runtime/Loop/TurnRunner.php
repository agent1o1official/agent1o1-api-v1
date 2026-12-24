<?php

declare(strict_types=1);

namespace App\Services\Runtime\Loop;

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\DecidesInBackground;
use App\Contracts\Runtime\SessionHost;
use App\Contracts\Runtime\TunesModel;
use App\Data\Ai\AiCallOutcome;
use App\Data\Ai\AiCallRequest;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnErrorCode;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnActivity;
use App\Events\Runtime\TurnFinished;
use App\Exceptions\Ai\ModelUnavailable;
use App\Exceptions\Billing\CostLimitReached;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Workspaces\WorkspaceSuspended;
use App\Jobs\Runtime\ResumeTurnJob;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\Credits\CreditHolds;
use App\Services\Runs\LiveEvents;
use App\Services\Runtime\Context\KnowledgeCitations;
use App\Services\Runtime\Context\PromptFiles;
use App\Services\Runtime\Context\TurnContext;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\SubAgents\SubagentTasks;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\Error as StreamError;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use RuntimeException;
use Throwable;

/**
 * Run one turn from start to finish: stream the reply to the host's channels, log its tool calls, stop early when asked, and settle it.
 *
 * The turn is claimed with a conditional update, so two workers never run it.
 * It is charged once through AiCalls; a turn that throws isn't charged. When
 * it settles, the next waiting turn of the session starts.
 */
final readonly class TurnRunner
{
    private const float CANCEL_CHECK_SECONDS = 1.0;

    private const int WITHOUT_PROVIDER_WEB_MINUTES = 60;

    private const int MAX_SAVED_REASONING = 20000;

    public function __construct(
        private SessionHosts $hosts,
        private TurnContext $context,
        private AiCalls $calls,
        private CreditGate $creditGate,
        private TurnLoop $loop,
        private SubagentTasks $subagents,
        private PromptFiles $files,
        private KnowledgeCitations $citations,
        private LiveEvents $live,
        private CreditHolds $holds,
    ) {}

    /** Run the turn. */
    public function run(Turn $turn): void
    {
        if (! $this->claim($turn)) {
            return;
        }

        $turn->refresh();
        $session = $turn->session;
        $host = $this->hosts->for($session);
        $this->loop->changed($turn);

        try {
            if ($turn->isCancelRequested()) {
                $this->settle($turn, '', TurnStatus::Cancelled);

                return;
            }

            $this->creditGate->assertCanSpend($session->workspace);
            $model = $host->model($session);
            $turn->forceFill(['model' => $model])->save();
            $agent = $this->context->agentFor($turn, $host, $model);

            $outcome = $this->holds->during(
                $session->workspace,
                config()->integer('billing.holds.assistant_reply'),
                fn (): AiCallOutcome => $this->calls->run(
                    $this->callFor($turn, $session, $host, $model),
                    fn (array $providers): array => $this->answer($turn, $host, $agent, $providers),
                ),
                fn () => $this->creditGate->assertCanSpend($session->workspace),
            );

            [$text, $cancelled, $calls, $results, $reasoning, $cutOff] = $outcome->result;
            $turn->forceFill(['credits' => $turn->credits + $outcome->credits, 'usage' => $this->addUsage($turn->usage ?? [], $outcome->usage->toArray())])->save();

            if (! $cancelled && $agent->ranOutOfTime()) {
                $this->carryOn($turn, $text, $calls, $results, $reasoning);

                return;
            }

            $this->settle($turn, $text, $cancelled ? TurnStatus::Cancelled : TurnStatus::Completed, $calls, $results, $reasoning, $cutOff);
        } catch (Throwable $exception) {
            if (! $exception instanceof InsufficientCredits && ! $exception instanceof CostLimitReached && ! $exception instanceof ModelUnavailable && ! $exception instanceof WorkspaceSuspended) {
                report($exception);
            }

            $this->fail($turn, $exception);
        }
    }

    /**
     * Build the turn's model call: on the catalogue model, or straight on the host's provider when the catalogue has no such model.
     */
    private function callFor(Turn $turn, Session $session, SessionHost $host, string $model): AiCallRequest
    {
        $settings = $host instanceof TunesModel ? $host->modelSettings($session) : null;
        $direct = $settings?->provider !== null && ! ModelCatalog::query()->where('slug', $model)->where('is_active', true)->exists();

        return new AiCallRequest(
            $session->workspace,
            'runtime_turn',
            userId: $session->user_id,
            model: $direct ? null : $model,
            provider: $direct ? $settings->provider : null,
            providerModel: $direct ? $settings->providerModel : null,
            chargedFor: $turn->continuations === 0 ? $turn : $turn->userMessage,
            reason: $host->chargeReason(),
            preference: $direct ? null : $settings?->source,
        );
    }

    /**
     * Get the model's answer; when the provider refuses the call before anything happened, perhaps over its web tools, answer without them, and leave them out for a while if that worked.
     *
     * @param  array<string, string>  $providers
     *
     * @return array{0: string, 1: bool, 2: list<array<mixed>>, 3: list<array<mixed>>, 4: string, 5: bool}
     */
    private function answer(Turn $turn, SessionHost $host, RuntimeAgent $agent, array $providers): array
    {
        $ask = fn (bool $providerWeb): array => $this->consume($turn, $host, $agent->on($providers, $providerWeb)->stream($turn->userMessage->content, $this->files->for($turn->userMessage, $turn->session->workspace_id), provider: $providers));
        $refused = 'provider-web-refused:'.implode(',', array_keys($providers));
        $before = $turn->toolCalls()->count();

        try {
            return $ask(! Cache::has($refused));
        } catch (RateLimitedException|RequestException $exception) {
            if (! $agent->usesProviderWeb() || $turn->toolCalls()->count() !== $before) {
                throw $exception;
            }

            $answer = $ask(false);
            Cache::put($refused, true, now()->addMinutes(self::WITHOUT_PROVIDER_WEB_MINUTES));

            return $answer;
        }
    }

    /**
     * Save what a turn did so far and queue it to carry on, as the same turn, so nobody is told it finished.
     *
     * @param  list<array<mixed>>  $calls
     * @param  list<array<mixed>>  $results
     */
    private function carryOn(Turn $turn, string $text, array $calls, array $results, string $reasoning = ''): void
    {
        $session = $turn->session;
        $session->messages()->create(['turn_id' => $turn->id, 'role' => MessageRole::Assistant, 'content' => trim($text), 'tool_calls' => $calls ?: null, 'tool_results' => $results ?: null, 'meta' => $this->reasoningMeta($reasoning)]);
        $next = $session->messages()->create([
            'turn_id' => $turn->id,
            'role' => MessageRole::Decision,
            'content' => 'You are partway through a long job; carry on from where you stopped, without repeating what is done. The person hasn\'t seen what you wrote so far, so your final reply must make sense on its own.',
            'attachments' => $turn->userMessage->attachments,
        ]);
        $turn->forceFill(['status' => TurnStatus::Queued, 'user_message_id' => $next->id, 'continuations' => $turn->continuations + 1])->save();
        $this->loop->changed($turn);
        dispatch(new RunTurnJob($turn->id));
    }

    /**
     * Add one stretch's usage to the turn's.
     *
     * @param  array<string, mixed>  $total
     * @param  array<string, mixed>  $usage
     *
     * @return array<string, mixed>
     */
    private function addUsage(array $total, array $usage): array
    {
        foreach ($usage as $key => $value) {
            $total[$key] = is_int($value) && is_int($total[$key] ?? null) ? $total[$key] + $value : $value;
        }

        return $total;
    }

    /** Fail a turn whose worker died, so its session is free again. */
    public function failLost(Turn $turn): void
    {
        $this->fail($turn, new RuntimeException('The turn stopped before it finished.'), TurnErrorCode::Stale);
    }

    /** Move a queued turn to running, unless another worker already did. */
    private function claim(Turn $turn): bool
    {
        return Turn::query()->whereKey($turn->id)->where('status', TurnStatus::Queued)->update(['status' => TurnStatus::Running, 'started_at' => now(), 'updated_at' => now()]) === 1;
    }

    /**
     * Pull the stream to its end, relaying text and the model's reasoning in chunks and tool activity, and logging each tool call; stop pulling when the turn is cancelled. The last value tells whether the model still wanted to call tools when its steps ran out.
     *
     * @return array{0: string, 1: bool, 2: list<array<mixed>>, 3: list<array<mixed>>, 4: string, 5: bool}
     */
    private function consume(Turn $turn, SessionHost $host, StreamableAgentResponse $stream): array
    {
        $text = '';
        $buffer = '';
        $reasoning = '';
        $reasoned = '';
        $calls = [];
        $results = [];
        $cutOff = false;
        $checked = microtime(true);
        $chunk = config()->integer('runtime.chunk_bytes');

        foreach ($stream as $event) {
            if ($event instanceof ReasoningDelta) {
                $reasoning .= $event->delta;
                $reasoned .= $event->delta;

                if (strlen($reasoning) >= $chunk) {
                    $this->show(new TurnActivity($turn, $host, 'reasoning', ['delta' => $reasoning]));
                    $reasoning = '';
                }

                continue;
            }

            $reasoning = $this->flushReasoning($turn, $host, $reasoning);

            if ($event instanceof TextDelta) {
                $text .= $event->delta;
                $buffer .= $event->delta;

                if (strlen($buffer) >= $chunk) {
                    $this->show(new TurnActivity($turn, $host, 'delta', ['delta' => $buffer]));
                    $buffer = '';
                }
            } elseif ($event instanceof ToolCallEvent) {
                $calls[] = $event->toolCall->toArray();
                $turn->toolCalls()->updateOrCreate(['tool_call_id' => $event->toolCall->id], ['session_id' => $turn->session_id, 'tool' => $event->toolCall->name, 'arguments' => $event->toolCall->arguments, 'status' => ToolCallStatus::Running, 'started_at' => now()]);
                $this->show(new TurnActivity($turn, $host, 'tool-started', ['tool_call_id' => $event->toolCall->id, 'name' => $event->toolCall->name]));
            } elseif ($event instanceof ToolResultEvent && ! $event->preliminary) {
                $results[] = $event->toolResult->toArray();
                $output = $event->error ?? (is_scalar($event->toolResult->result) ? (string) $event->toolResult->result : json_encode($event->toolResult->result));
                $turn->toolCalls()->where('tool_call_id', $event->toolResult->id)->where('status', ToolCallStatus::Running)->update(['result' => $output, 'status' => $event->successful ? ToolCallStatus::Succeeded : ToolCallStatus::Failed, 'finished_at' => now(), 'updated_at' => now()]);
                $this->show(new TurnActivity($turn, $host, 'tool-finished', ['tool_call_id' => $event->toolResult->id, 'name' => $event->toolResult->name, 'successful' => $event->successful]));
            } elseif ($event instanceof StreamEnd) {
                $cutOff = $event->reason === FinishReason::ToolCalls->value;
            } elseif ($event instanceof StreamError && ! $event->recoverable) {
                throw new RuntimeException("Provider stream error: {$event->message}");
            }

            if (microtime(true) - $checked >= self::CANCEL_CHECK_SECONDS) {
                $checked = microtime(true);
                $turn->touch();

                if ($turn->isCancelRequested()) {
                    $this->flush($turn, $host, $buffer);

                    return [$text, true, $calls, $results, $reasoned, false];
                }
            }
        }

        $this->flush($turn, $host, $buffer);

        $this->flushReasoning($turn, $host, $reasoning);

        return [$text, $turn->isCancelRequested(), $calls, $results, $reasoned, $cutOff];
    }

    /** Broadcast a step of the turn, numbered and kept a while for apps that reconnect. */
    private function show(TurnActivity $activity): void
    {
        $activity->seq = $this->live->record($activity->turnId, $activity->broadcastAs(), $activity->broadcastWith());

        event($activity);
    }

    /**
     * Keep the model's reasoning with its reply, so it is still there after a reload; the longest part is cut off.
     *
     * @return ?array{reasoning: string}
     */
    private function reasoningMeta(string $reasoning): ?array
    {
        $reasoning = trim($reasoning);

        return $reasoning === '' ? null : ['reasoning' => mb_substr($reasoning, 0, self::MAX_SAVED_REASONING)];
    }

    /** Send what is left of the reasoning before anything else is shown, and get the empty buffer. */
    private function flushReasoning(Turn $turn, SessionHost $host, string $reasoning): string
    {
        if ($reasoning !== '') {
            $this->show(new TurnActivity($turn, $host, 'reasoning', ['delta' => $reasoning]));
        }

        return '';
    }

    /** Send what is left of the reply's text. */
    private function flush(Turn $turn, SessionHost $host, string $buffer): void
    {
        if ($buffer !== '') {
            $this->show(new TurnActivity($turn, $host, 'delta', ['delta' => $buffer]));
        }
    }

    /**
     * Write the reply and settle the turn, then start the next waiting one.
     *
     * @param  list<array<mixed>>  $calls
     * @param  list<array<mixed>>  $results
     */
    private function settle(Turn $turn, string $text, TurnStatus $status, array $calls = [], array $results = [], string $reasoning = '', bool $cutOff = false): void
    {
        [$text, $citations] = $this->citations->number($turn->session, $text, $results);

        if ($status === TurnStatus::Completed && ! $this->hosts->for($turn->session) instanceof DecidesInBackground && $this->holdsCalls($turn)) {
            $status = TurnStatus::AwaitingApproval;
        }

        $reply = trim($text) === '' && $calls === [] ? null : $turn->session->messages()->create([
            'turn_id' => $turn->id,
            'role' => MessageRole::Assistant,
            'content' => trim($text),
            'tool_calls' => $calls ?: null,
            'tool_results' => $results ?: null,
            'usage' => $turn->usage,
            'citations' => $citations ?: null,
            'meta' => [...$this->reasoningMeta($reasoning) ?? [], ...($cutOff && $status === TurnStatus::Completed ? ['step_limit' => true] : [])] ?: null,
        ]);

        if ($status === TurnStatus::Cancelled) {
            $this->withdrawUnlessBackground($turn, 'The person stopped it.');
        }

        $turn->forceFill(['status' => $status, 'reply_message_id' => $reply?->id, 'finished_at' => $status === TurnStatus::AwaitingApproval ? null : now()])->save();

        // The outcome is saved, so anything failing from here on is only reported: it must not turn a settled turn into a failed one.
        rescue(function () use ($turn): void {
            $turn->session->forceFill(['last_activity_at' => now()])->save();
            $this->loop->changed($turn);
        });
        rescue(function () use ($turn): void {
            $this->subagents->track($turn);
        });
        rescue(function () use ($turn): void {
            event(new TurnFinished($turn));
        });
        rescue(function () use ($turn): void {
            $this->loop->startNext($turn->session);
        });

        if ($status === TurnStatus::AwaitingApproval && ! $turn->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->exists()) {
            dispatch(new ResumeTurnJob($turn->id));
        }
    }

    /**
     * Determine if the turn holds calls that wait on a decision or were decided before it settled.
     */
    private function holdsCalls(Turn $turn): bool
    {
        return $turn->toolCalls()
            ->whereNull('finished_at')
            ->whereIn('status', [ToolCallStatus::AwaitingApproval, ToolCallStatus::Approved, ToolCallStatus::Rejected, ToolCallStatus::Expired])
            ->exists();
    }

    /** Withdraw what an ended turn asked for, unless its host runs decisions on their own. */
    private function withdrawUnlessBackground(Turn $turn, string $note): void
    {
        if (! $this->hosts->for($turn->session) instanceof DecidesInBackground) {
            $this->loop->withdraw($turn, $note);
        }
    }

    /** Fail the turn with a reason safe to show, then start the next waiting one. */
    private function fail(Turn $turn, Throwable $exception, ?TurnErrorCode $code = null): void
    {
        $code ??= match (true) {
            $exception instanceof InsufficientCredits => TurnErrorCode::InsufficientCredits,
            $exception instanceof CostLimitReached => TurnErrorCode::CostLimitReached,
            $exception instanceof ModelUnavailable => TurnErrorCode::ModelUnavailable,
            $exception instanceof RateLimitedException, $exception instanceof ProviderOverloadedException, $exception instanceof ProviderConnectionException => TurnErrorCode::ProviderBusy,
            default => TurnErrorCode::Unknown,
        };

        $turn->toolCalls()->where('status', ToolCallStatus::Running)->update(['status' => ToolCallStatus::Failed, 'finished_at' => now(), 'updated_at' => now()]);
        $this->withdrawUnlessBackground($turn, 'The answer failed before this was decided.');
        $turn->forceFill([
            'status' => TurnStatus::Failed,
            'error_code' => $code,
            'error' => match ($code) {
                TurnErrorCode::Unknown => 'Something went wrong while answering. Please try again.',
                TurnErrorCode::Stale => 'The turn stopped before it finished. Please try again.',
                TurnErrorCode::ProviderBusy => 'The AI model is busy or over its limit right now. Try again in a minute, or pick another model.',
                default => $exception->getMessage(),
            },
            'finished_at' => now(),
        ])->save();
        $this->loop->changed($turn);
        $this->subagents->track($turn);
        event(new TurnFinished($turn));
        $this->loop->startNext($turn->session);
    }
}
