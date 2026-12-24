<?php

declare(strict_types=1);

namespace App\Services\Ai\Calls;

use App\Actions\Billing\DeductCredits;
use App\Data\Ai\AiCallOutcome;
use App\Data\Ai\AiCallRequest;
use App\Data\Ai\TokenUsage;
use App\Enums\Ai\AiCallKind;
use App\Enums\Ai\AiCallStatus;
use App\Exceptions\Ai\ModelUnavailable;
use App\Exceptions\Billing\CostLimitReached;
use App\Models\Ai\AiCallEvent;
use App\Services\Ai\Routing\AiRouter;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Billing\Credits\CreditHolds;
use App\Services\Billing\Guardrails\CostGuard;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Make an AI call for a workspace: check its spend limits, route it, log it, and charge it once.
 *
 * The callback gets the providers to try, first choice first, as Laravel AI
 * takes them. Every provider call it makes is logged by RecordAiCalls; the
 * successful ones are priced together as one turn and charged to the workspace.
 * A call that throws is logged but not charged. While a billed call runs, credits
 * are set aside for it, so work started beside it sees what is left.
 */
final readonly class AiCalls
{
    private const string WORKFLOW_STEP = 'workflow_step';

    public function __construct(
        private CostGuard $guard,
        private AiRouter $router,
        private AiCallContext $context,
        private CreditMeter $meter,
        private DeductCredits $deductCredits,
        private CreditHolds $holds,
    ) {}

    /**
     * Make the call.
     *
     * @template TResult
     *
     * @param  Closure(array<string, string>): TResult  $call
     *
     * @return AiCallOutcome<TResult>
     *
     * @throws CostLimitReached
     * @throws ModelUnavailable
     */
    public function run(AiCallRequest $request, Closure $call): AiCallOutcome
    {
        $this->guard->assertCanStart($request->workspace);
        $billed = $request->charge || $request->feature === self::WORKFLOW_STEP;

        return $this->holds->during($request->workspace, $billed ? config()->integer('billing.holds.ai_call') : 0, fn (): AiCallOutcome => $this->make($request, $call));
    }

    /**
     * Route, make, log and charge the call.
     *
     * @template TResult
     *
     * @param  Closure(array<string, string>): TResult  $call
     *
     * @return AiCallOutcome<TResult>
     *
     * @throws ModelUnavailable
     */
    private function make(AiCallRequest $request, Closure $call): AiCallOutcome
    {
        $providers = $this->providersFor($request);
        $callId = (string) Str::uuid7();
        $startedAt = microtime(true);

        $result = $this->context->run([
            'call_id' => $callId,
            'workspace_id' => $request->workspace->id,
            'user_id' => $request->userId,
            'feature' => $request->feature,
            'run_id' => $request->runId,
            'subject_type' => $request->subject?->getMorphClass(),
            'subject_id' => is_scalar($subjectKey = $request->subject?->getKey()) ? (string) $subjectKey : null,
        ], fn (): mixed => $call($providers));

        $calls = AiCallEvent::query()->where('call_id', $callId)->where('status', AiCallStatus::Ok)->oldest('occurred_at')->get();
        $usage = $calls->reduce(fn (TokenUsage $total, AiCallEvent $event): TokenUsage => $total->add($event->tokenUsage()), new TokenUsage);
        $credits = $this->creditsFor($calls, $usage, microtime(true) - $startedAt);
        $chargedFor = $request->chargedFor ?? $calls->first();

        if ($request->charge && $credits > 0 && $chargedFor !== null) {
            $this->deductCredits->handle($request->workspace, $credits, $chargedFor, $request->reason ?? Str::headline($request->feature));
        }

        $last = $calls->last();

        return new AiCallOutcome($result, $usage, $request->charge ? $credits : 0, $callId, $last->own_key ?? false, $last?->provider, $last?->model);
    }

    /**
     * Route the call to its catalogue model, or to its provider.
     *
     * @return array<string, string>
     *
     * @throws ModelUnavailable
     */
    private function providersFor(AiCallRequest $request): array
    {
        if ($request->model !== null) {
            return $this->router->forCatalog($request->model, $request->workspace->id, $request->userId, $request->personal, $request->preference);
        }

        if ($request->provider !== null) {
            return [$this->router->forProvider($request->provider, $request->workspace->id, $request->userId) => $request->providerModel ?? ''];
        }

        throw new InvalidArgumentException('An AI call needs a catalogue model or a provider.');
    }

    /**
     * Price the successful calls as one turn, on the provider that answered last.
     *
     * Text pays tokens, tool calls, compute and the fee; other kinds pay their
     * tokens, and nothing on the workspace's own key.
     *
     * @param  Collection<int, AiCallEvent>  $calls
     */
    private function creditsFor(Collection $calls, TokenUsage $usage, float $seconds): int
    {
        $last = $calls->last();

        if ($last === null) {
            return 0;
        }

        $record = [...$usage->toArray(), 'provider' => $last->provider, 'model' => $last->model, 'own_key' => $last->own_key];

        if ($calls->every(fn (AiCallEvent $event): bool => $event->kind === AiCallKind::Text)) {
            return $this->meter->chatTurn([...$record, 'tool_call_count' => $calls->sum('tool_calls'), 'duration_seconds' => $seconds])['total'];
        }

        return $last->own_key ? 0 : $this->meter->tokens($record);
    }
}
