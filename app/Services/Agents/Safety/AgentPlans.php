<?php

declare(strict_types=1);

namespace App\Services\Agents\Safety;

use App\Enums\Agents\PlanStatus;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentPlan;
use Illuminate\Support\Facades\DB;

/** The plans people approved: keep one, and let each of its steps run once. */
final readonly class AgentPlans
{
    /**
     * Keep an approved plan, replacing the one before.
     *
     * @param  list<array{tool: string, summary: string, arguments: array<string, mixed>, done: bool}>  $steps
     */
    public function approve(AgentConversation $conversation, string $goal, array $steps): AgentPlan
    {
        return DB::transaction(function () use ($conversation, $goal, $steps): AgentPlan {
            AgentPlan::query()->where('conversation_id', $conversation->id)->where('status', PlanStatus::Active)->update(['status' => PlanStatus::Replaced]);

            return AgentPlan::query()->create(['conversation_id' => $conversation->id, 'goal' => $goal, 'steps' => $steps, 'status' => PlanStatus::Active]);
        });
    }

    /** Determine whether the conversation's latest plan was approved, even if all its steps are taken. */
    public function hasPlan(string $conversationId): bool
    {
        return AgentPlan::query()->where('conversation_id', $conversationId)->whereIn('status', [PlanStatus::Active, PlanStatus::Done])->exists();
    }

    /**
     * Take the first step left for a tool whose arguments the call keeps to, getting its summary; null when no step covers it.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function take(string $conversationId, string $tool, array $arguments): ?string
    {
        return DB::transaction(function () use ($conversationId, $tool, $arguments): ?string {
            $plan = AgentPlan::query()->where('conversation_id', $conversationId)->where('status', PlanStatus::Active)->lockForUpdate()->first();
            $steps = $plan->steps ?? [];
            $index = array_find_key($steps, fn (array $step): bool => ! $step['done'] && $step['tool'] === $tool && array_all($step['arguments'], fn (mixed $expected, string $key): bool => $this->loosely($arguments[$key] ?? null) === $this->loosely($expected)));

            if (! $plan instanceof AgentPlan || $index === null) {
                return null;
            }

            $steps[$index]['done'] = true;
            $plan->update(['steps' => $steps, 'status' => array_all($steps, fn (array $step): bool => $step['done']) ? PlanStatus::Done : PlanStatus::Active]);

            return $steps[$index]['summary'];
        });
    }

    /** Skip a step the person no longer wants, so it won't run; the plan is done once nothing is left. */
    public function skip(AgentPlan $plan, int $index): AgentPlan
    {
        return DB::transaction(function () use ($plan, $index): AgentPlan {
            $locked = AgentPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $steps = $locked->steps;

            if (isset($steps[$index]) && ! $steps[$index]['done']) {
                $steps[$index] = [...$steps[$index], 'done' => true, 'skipped' => true];
                $locked->update(['steps' => $steps, 'status' => array_all($steps, fn (array $step): bool => $step['done']) ? PlanStatus::Done : PlanStatus::Active]);
            }

            return $locked;
        });
    }

    /**
     * Get the steps of a plan still to run.
     *
     * @return list<array{tool: string, summary: string, arguments: array<string, mixed>, done: bool, skipped?: bool}>
     */
    public function remaining(AgentPlan $plan): array
    {
        return array_values(array_filter($plan->steps, fn (array $step): bool => ! $step['done']));
    }

    /** Compare as a person would: the model restates arguments rather than copying them. */
    private function loosely(mixed $value): string
    {
        return mb_strtolower(trim(is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value)));
    }
}
