<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\SlackStepHandler;
use App\Enums\Channels\SlackStepStatus;
use App\Exceptions\Channels\SlackStepRefused;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Runs\Run;
use App\Services\Channels\Drivers\SlackDriver;
use Illuminate\Container\Attributes\Singleton;
use Throwable;

/** Know the Slack custom steps areas offer, start them, and tell Slack how each ended. */
#[Singleton]
final class SlackSteps
{
    /** @var array<string, SlackStepHandler> */
    private array $handlers = [];

    public function __construct(private readonly SlackDriver $slack) {}

    /** Register a handler. */
    public function register(SlackStepHandler $handler): void
    {
        $this->handlers[$handler->callbackId()] = $handler;
    }

    /** Start a step, failing it in Slack when no handler knows it or the handler refuses. */
    public function start(SlackWorkflowStep $step): void
    {
        $handler = $this->handlers[$step->callback_id] ?? null;

        try {
            if (! $handler instanceof SlackStepHandler) {
                throw new SlackStepRefused("This app has no step called {$step->callback_id}.");
            }

            $handler->start($step);
        } catch (SlackStepRefused $exception) {
            $this->fail($step, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($step, 'The step could not start. Try again.');
        }
    }

    /**
     * Get what a finished run hands Slack, as its step's kind puts it.
     *
     * @return array<string, string>
     */
    public function outputsFor(SlackWorkflowStep $step, Run $run): array
    {
        $handler = $this->handlers[$step->callback_id] ?? null;

        return $handler instanceof SlackStepHandler ? $handler->outputs($step, $run) : ['status' => $run->status->value];
    }

    /**
     * Hand Slack the step's outputs.
     *
     * @param  array<string, mixed>  $outputs
     */
    public function complete(SlackWorkflowStep $step, array $outputs): void
    {
        if ($step->status !== SlackStepStatus::Running) {
            return;
        }

        $this->slack->completeFunction($step, $outputs);
        $step->forceFill(['status' => SlackStepStatus::Completed, 'outputs' => $outputs])->save();
    }

    /** Hand Slack the step's error. */
    public function fail(SlackWorkflowStep $step, string $error): void
    {
        if ($step->status !== SlackStepStatus::Running) {
            return;
        }

        $this->slack->failFunction($step, $error);
        $step->forceFill(['status' => SlackStepStatus::Failed, 'error' => $error])->save();
    }
}
