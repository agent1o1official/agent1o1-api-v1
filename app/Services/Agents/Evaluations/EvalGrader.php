<?php

declare(strict_types=1);

namespace App\Services\Agents\Evaluations;

use App\Ai\Agents\Agents\EvalJudgeAgent;
use App\Data\Ai\AiCallRequest;
use App\Enums\Agents\EvalAssertionType;
use App\Models\Agents\AgentEvalRun;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Integrations\Nodes\Cast;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Grade one answer against a case's expectations.
 *
 * Text checks ignore case: a case that fails over "Refund" against "refund"
 * tests capitals, which no one means; a rubric can insist on exact wording.
 * A rubric no judge could answer fails with the reason, rather than passing.
 */
final readonly class EvalGrader
{
    public function __construct(private AiCalls $calls) {}

    /**
     * Grade every expectation.
     *
     * @param  list<array{type: string, value: string}>  $assertions
     * @param  list<string>  $toolCalls
     *
     * @return list<array{type: string, value: string, passed: bool, reason: ?string}>
     */
    public function grade(AgentEvalRun $run, string $model, string $input, string $answer, array $toolCalls, array $assertions): array
    {
        return array_map(fn (array $assertion): array => $this->one($run, $model, $input, $answer, $toolCalls, $assertion), $assertions);
    }

    /**
     * Grade one expectation.
     *
     * @param  list<string>  $toolCalls
     * @param  array{type: string, value: string}  $assertion
     *
     * @return array{type: string, value: string, passed: bool, reason: ?string}
     */
    private function one(AgentEvalRun $run, string $model, string $input, string $answer, array $toolCalls, array $assertion): array
    {
        $type = EvalAssertionType::tryFrom($assertion['type']);
        $value = $assertion['value'];
        $called = in_array(mb_strtolower(trim($value)), array_map(mb_strtolower(...), $toolCalls), true);

        [$passed, $reason] = match ($type) {
            EvalAssertionType::Contains => [str_contains(mb_strtolower($answer), mb_strtolower($value)), null],
            EvalAssertionType::NotContains => [! str_contains(mb_strtolower($answer), mb_strtolower($value)), null],
            EvalAssertionType::Equals => [mb_strtolower(trim($answer)) === mb_strtolower(trim($value)), null],
            EvalAssertionType::ToolCalled => [$called, null],
            EvalAssertionType::ToolNotCalled => [! $called, null],
            EvalAssertionType::Rubric => $this->judge($run, $model, $value, $input, $answer),
            null => [false, "Unknown expectation \"{$assertion['type']}\"."],
        };

        return ['type' => $assertion['type'], 'value' => $value, 'passed' => $passed, 'reason' => $reason];
    }

    /**
     * Ask the judge model, charged to the run.
     *
     * @return array{0: bool, 1: ?string}
     */
    private function judge(AgentEvalRun $run, string $model, string $rubric, string $input, string $answer): array
    {
        try {
            $outcome = $this->calls->run(
                new AiCallRequest($run->workspace, 'agent_eval_judge', model: $model, chargedFor: $run, reason: 'Agent evaluation'),
                fn (array $providers): StructuredAgentResponse => new EvalJudgeAgent()->prompt(EvalJudgeAgent::promptFor($rubric, $input, $answer), provider: $providers),
            );
        } catch (Throwable $e) {
            report($e);

            return [false, 'The judge model could not be reached.'];
        }

        $verdict = $outcome->result->toArray();

        return [($verdict['passed'] ?? false) === true, Cast::string($verdict['reason'] ?? '') ?: null];
    }
}
