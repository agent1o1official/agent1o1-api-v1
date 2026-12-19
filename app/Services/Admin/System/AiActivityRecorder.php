<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use Laravel\Ai\Events\ProviderFailedOver;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Tools\ToolNameResolver;
use Laravel\Pulse\Pulse;

/**
 * Record every AI step and tool call for Pulse, from Laravel AI's own events, whatever started it: how long it took, the
 * input it read and how much of that the prompt cache served, what failed, and which models were failed over from.
 */
final class AiActivityRecorder
{
    /** @var list<class-string> */
    public array $listen = [StepCompleted::class, ToolInvoked::class, ToolFailed::class, ProviderFailedOver::class];

    /** Create a new recorder instance. */
    public function __construct(private readonly Pulse $pulse) {}

    /** Record an event. */
    public function record(StepCompleted|ToolInvoked|ToolFailed|ProviderFailedOver $event): void
    {
        match (true) {
            $event instanceof StepCompleted => $this->step($event),
            $event instanceof ToolInvoked => $this->pulse->record('ai_tool', ToolNameResolver::resolve($event->tool), (int) round($event->time))->avg()->max()->count(),
            $event instanceof ToolFailed => $this->pulse->record('ai_tool_failure', ToolNameResolver::resolve($event->tool))->count(),
            $event instanceof ProviderFailedOver => $this->pulse->record('ai_failover', "{$event->provider->name()}:{$event->model}")->count(),
        };
    }

    /** Record one step of a model. */
    private function step(StepCompleted $event): void
    {
        $model = "{$event->provider->name()}:{$event->model}";
        $usage = $event->response->usage;

        $this->pulse->record('ai_step', $model, (int) round($event->time))->avg()->max()->count();
        $this->pulse->record('ai_input_tokens', $model, $usage->inputTokens)->sum();
        $this->pulse->record('ai_cache_read_tokens', $model, (int) $usage->cacheReadInputTokens)->sum();
    }
}
