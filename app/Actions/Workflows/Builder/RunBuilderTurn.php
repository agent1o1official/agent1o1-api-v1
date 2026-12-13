<?php

declare(strict_types=1);

namespace App\Actions\Workflows\Builder;

use App\Ai\Agents\Workflows\WorkflowBuilderAgent;
use App\Ai\Agents\Workflows\WorkflowTitleAgent;
use App\Data\Ai\AiCallRequest;
use App\Enums\Workflows\BuilderMessageStatus;
use App\Events\Workflows\BuilderActivity;
use App\Exceptions\Ai\ModelUnavailable;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Workflows\Builder\BuilderModels;
use App\Services\Workflows\Builder\DraftDiff;
use App\Services\Workflows\Builder\MessageReferences;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Streaming\Events\Error as StreamError;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;
use RuntimeException;
use Throwable;

/**
 * Answer one builder message: stream the agent's reply to the session's channel, write it with what it changed, and charge it.
 *
 * It runs on the member's pick, falling back to the assistant's own model when
 * the pick can't be routed. A failed turn keeps the edits it made, isn't
 * charged, and is left for the member to send again.
 *
 * @phpstan-import-type Graph from Workflow
 */
final readonly class RunBuilderTurn
{
    public const string OUT_OF_STEPS_NOTE = "I ran out of steps before finishing. Everything I've built so far is on the canvas: say \"continue\" and I'll pick up where I left off.";

    private const int CHUNK_BYTES = 400;

    public function __construct(
        private AiCalls $calls,
        private BuilderModels $models,
        private MessageReferences $references,
    ) {}

    /** Run the turn. */
    public function handle(WorkflowBuilderSession $session, WorkflowBuilderMessage $userMessage, WorkflowBuilderMessage $reply): void
    {
        if ($reply->processing_status !== BuilderMessageStatus::Pending) {
            return;
        }

        $reply->update(['processing_status' => BuilderMessageStatus::Processing]);
        $this->send($session, $reply, 'status', ['status' => BuilderMessageStatus::Processing->value]);

        $graphBefore = $session->currentGraph();
        $lockBefore = $session->draft_lock_version;

        try {
            [$turn, $slug] = $this->runOnModel($session, $userMessage, $reply);
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($session, $reply, $graphBefore);

            return;
        }

        $session->refresh();
        $reply->update([
            'content' => $turn['cut_off'] ? trim($turn['text']."\n\n".self::OUT_OF_STEPS_NOTE) : $turn['text'],
            'processing_status' => BuilderMessageStatus::Completed,
            'actions' => DraftDiff::between($graphBefore, $session->currentGraph()),
            'draft_version_id' => $session->draft_lock_version > $lockBefore ? $session->draftVersions()->latest()->latest('id')->value('id') : null,
            'model_catalog_id' => $this->models->entry($slug)?->id,
        ]);
        $session->forceFill(['last_activity_at' => now()])->save();

        $this->send($session, $reply, 'status', ['status' => BuilderMessageStatus::Completed->value, 'title' => $session->title, 'draft_lock_version' => $session->draft_lock_version]);
    }

    /**
     * Mark a reply failed, as when its worker gave up on it.
     *
     * @param  ?Graph  $graphBefore
     */
    public function fail(WorkflowBuilderSession $session, WorkflowBuilderMessage $reply, ?array $graphBefore = null): void
    {
        $session->refresh();
        $reply->update([
            'processing_status' => BuilderMessageStatus::Failed,
            'error_message' => WorkflowBuilderSession::FAILURE_MESSAGE,
            'actions' => $graphBefore !== null ? DraftDiff::between($graphBefore, $session->currentGraph()) : $reply->actions,
        ]);

        $this->send($session, $reply, 'status', ['status' => BuilderMessageStatus::Failed->value, 'error_message' => WorkflowBuilderSession::FAILURE_MESSAGE, 'draft_lock_version' => $session->draft_lock_version]);
    }

    /**
     * Run the turn on the first model that can be routed.
     *
     * @return array{0: array{text: string, cut_off: bool}, 1: string}
     *
     * @throws ModelUnavailable
     */
    private function runOnModel(WorkflowBuilderSession $session, WorkflowBuilderMessage $userMessage, WorkflowBuilderMessage $reply): array
    {
        $slugs = $this->models->slugsFor($userMessage->modelCatalog, $session->workspace_id);
        $unavailable = null;

        foreach ($slugs as $slug) {
            try {
                $outcome = $this->calls->run(
                    new AiCallRequest($session->workspace, 'workflow_builder', userId: $userMessage->user_id, model: $slug, chargedFor: $reply, reason: 'Workflow builder'),
                    fn (array $providers): array => $this->stream($session, $userMessage, $reply, $providers),
                );

                return [$outcome->result, $slug];
            } catch (ModelUnavailable $exception) {
                $unavailable = $exception;
            }
        }

        throw $unavailable ?? new RuntimeException('No model can run the builder turn.');
    }

    /**
     * Stream the agent's reply, relaying text in chunks, tool calls and draft changes; then name an untitled session.
     *
     * @param  array<string, string>  $providers
     *
     * @return array{text: string, cut_off: bool}
     */
    private function stream(WorkflowBuilderSession $session, WorkflowBuilderMessage $userMessage, WorkflowBuilderMessage $reply, array $providers): array
    {
        $prompt = implode("\n\n", array_filter([$userMessage->content, $this->references->describe($userMessage)]));
        $stream = new WorkflowBuilderAgent($session, $userMessage->id, $userMessage->user, $userMessage->mode)->stream($prompt, provider: $providers);

        $text = '';
        $buffer = '';
        $endReason = null;
        $lastLock = $session->draft_lock_version;

        foreach ($stream as $event) {
            if ($event instanceof ToolResult && $event->preliminary) {
                continue;
            }

            if ($event instanceof TextDelta) {
                $text .= $event->delta;
                $buffer .= $event->delta;

                if (strlen($buffer) >= self::CHUNK_BYTES) {
                    $this->send($session, $reply, 'delta', ['delta' => $buffer]);
                    $buffer = '';
                }

                continue;
            }

            match (true) {
                $event instanceof ToolCall => $this->send($session, $reply, 'tool-call', ['id' => $event->toolCall->id, 'name' => $event->toolCall->name, 'arguments' => $event->toolCall->arguments]),
                $event instanceof ToolResult => $this->send($session, $reply, 'tool-result', ['id' => $event->toolResult->id, 'name' => $event->toolResult->name, 'output' => $event->error ?? (is_scalar($event->toolResult->result) ? (string) $event->toolResult->result : json_encode($event->toolResult->result)), 'successful' => $event->successful]),
                $event instanceof StreamError && ! $event->recoverable => throw new RuntimeException("Provider stream error: {$event->message}"),
                $event instanceof StreamEnd => $endReason = $event->reason,
                default => null,
            };

            if ($event instanceof ToolResult && $session->draft_lock_version !== $lastLock) {
                $lastLock = $session->draft_lock_version;
                $this->send($session, $reply, 'draft', ['draft_lock_version' => $lastLock, 'label' => $session->draftVersions()->latest()->latest('id')->value('label')]);
            }
        }

        if ($buffer !== '') {
            $this->send($session, $reply, 'delta', ['delta' => $buffer]);
        }

        $this->nameSession($session, $userMessage, $providers);

        return ['text' => trim($text), 'cut_off' => $endReason === FinishReason::ToolCalls->value];
    }

    /**
     * Name a still-untitled session after its first message; a failure keeps the default title.
     *
     * @param  array<string, string>  $providers
     */
    private function nameSession(WorkflowBuilderSession $session, WorkflowBuilderMessage $userMessage, array $providers): void
    {
        if ($session->title !== WorkflowBuilderSession::DEFAULT_TITLE) {
            return;
        }

        try {
            $title = new WorkflowTitleAgent()->prompt(mb_substr($userMessage->content, 0, 2000), provider: $providers)['title'] ?? null;
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        if (is_string($title) && trim($title) !== '') {
            $session->forceFill(['title' => mb_substr(trim($title), 0, 80)])->save();
        }
    }

    /**
     * Broadcast a step of the reply.
     *
     * @param  array<string, mixed>  $payload
     */
    private function send(WorkflowBuilderSession $session, WorkflowBuilderMessage $reply, string $type, array $payload): void
    {
        event(new BuilderActivity($session, $reply->id, $type, $payload));
    }
}
