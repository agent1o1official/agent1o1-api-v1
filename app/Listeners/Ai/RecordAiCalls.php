<?php

declare(strict_types=1);

namespace App\Listeners\Ai;

use App\Data\Ai\TokenUsage;
use App\Enums\Ai\AiCallKind;
use App\Enums\Ai\AiCallStatus;
use App\Models\Ai\AiCallEvent;
use App\Services\Ai\Calls\AiCallContext;
use App\Services\Ai\Routing\KeyRegistry;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Integrations\Secrets\PlatformSecrets;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Providers\Provider;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Ai\Events\AudioFailed;
use Laravel\Ai\Events\AudioGenerated;
use Laravel\Ai\Events\EmbeddingsFailed;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\ImageFailed;
use Laravel\Ai\Events\ImageGenerated;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Events\TranscriptionFailed;
use Laravel\Ai\Events\TranscriptionGenerated;
use Laravel\Ai\Responses\Data\Usage;
use Throwable;

/**
 * Log every AI call Laravel AI makes, with its tokens and what it cost the platform, against the call in scope.
 *
 * Logging never breaks a call: a failure to write is reported and dropped.
 */
final readonly class RecordAiCalls
{
    /** Features named by the folder an agent lives in under App\Ai\Agents. */
    private const array FEATURES = ['Orb' => 'orb', 'Agents' => 'agent_chat', 'Workflows' => 'workflow_builder', 'Pages' => 'pages', 'Admin' => 'admin'];

    public function __construct(
        private AiCallContext $context,
        private CreditMeter $meter,
        private PlatformSecrets $secrets,
    ) {}

    /** Log the call an event reports. */
    public function handle(StepCompleted|StepFailed|AgentFailedOver|EmbeddingsGenerated|ImageGenerated|AudioGenerated|TranscriptionGenerated|EmbeddingsFailed|ImageFailed|AudioFailed|TranscriptionFailed $event): void
    {
        match (true) {
            $event instanceof StepCompleted => $this->stepCompleted($event),
            $event instanceof StepFailed => $this->stepFailed($event),
            $event instanceof AgentFailedOver => $this->failedOver($event),
            $event instanceof EmbeddingsGenerated => $this->writeUnit(AiCallKind::Embeddings, $event->invocationId, $event->provider, $event->model, $event->response->usage, null),
            $event instanceof ImageGenerated => $this->writeUnit(AiCallKind::Image, $event->invocationId, $event->provider, $event->model, $event->response->usage, $event->response->images->count()),
            $event instanceof AudioGenerated => $this->writeUnit(AiCallKind::Audio, $event->invocationId, $event->provider, $event->model, $event->response->usage, null),
            $event instanceof TranscriptionGenerated => $this->transcribed($event),
            default => $this->unitFailed($event),
        };
    }

    /** Log an agent step that answered. */
    private function stepCompleted(StepCompleted $event): void
    {
        $this->write(AiCallKind::Text, $event->provider, $event->model, [
            'feature' => $this->featureFor($event->agent),
            'agent_class' => $event->agent::class,
            'invocation_id' => $event->invocationId,
            'step' => $event->stepNumber,
            'status' => AiCallStatus::Ok,
            'latency_ms' => (int) round($event->time),
            'tool_calls' => count($event->response->toolCalls),
        ], $event->response->usage);
    }

    /** Log an agent step that failed. */
    private function stepFailed(StepFailed $event): void
    {
        $this->write(AiCallKind::Text, $event->provider, $event->model, [
            'feature' => $this->featureFor($event->agent),
            'agent_class' => $event->agent::class,
            'invocation_id' => $event->invocationId,
            'step' => $event->stepNumber,
            'status' => AiCallStatus::Failed,
            'latency_ms' => (int) round($event->time),
            ...$this->error($event->exception),
        ], $event->usage);
    }

    /** Mark an agent's failed provider as failed over, logging it when its step wasn't. */
    private function failedOver(AgentFailedOver $event): void
    {
        $updated = AiCallEvent::query()
            ->where('invocation_id', $event->invocationId)
            ->where('provider', $this->providerOf($event->provider->name()))
            ->where('status', AiCallStatus::Failed)
            ->update(['status' => AiCallStatus::FailedOver]);

        if ($updated === 0) {
            $this->write(AiCallKind::Text, $event->provider, $event->model, [
                'feature' => $this->featureFor($event->agent),
                'agent_class' => $event->agent::class,
                'invocation_id' => $event->invocationId,
                'status' => AiCallStatus::FailedOver,
                ...$this->error($event->exception),
            ]);
        }
    }

    /** Log a transcription, with its length in seconds. */
    private function transcribed(TranscriptionGenerated $event): void
    {
        $seconds = $event->response->usage->audioSeconds;

        $this->writeUnit(AiCallKind::Transcription, $event->invocationId, $event->provider, $event->model, $event->response->usage, $seconds === null ? null : (int) ceil($seconds));
    }

    /** Log a failed embeddings, image, speech or transcription call. */
    private function unitFailed(EmbeddingsFailed|ImageFailed|AudioFailed|TranscriptionFailed $event): void
    {
        $kind = match (true) {
            $event instanceof EmbeddingsFailed => AiCallKind::Embeddings,
            $event instanceof ImageFailed => AiCallKind::Image,
            $event instanceof AudioFailed => AiCallKind::Audio,
            default => AiCallKind::Transcription,
        };

        $this->write($kind, $event->provider, $event->model, [
            'feature' => $this->context->get('feature') ?? $kind->value,
            'invocation_id' => $event->invocationId,
            'status' => AiCallStatus::Failed,
            ...$this->error($event->exception),
        ]);
    }

    /** Log a call that isn't an agent step. */
    private function writeUnit(AiCallKind $kind, string $invocationId, Provider $provider, string $model, Usage $usage, ?int $units): void
    {
        $this->write($kind, $provider, $model, [
            'feature' => $this->context->get('feature') ?? $kind->value,
            'invocation_id' => $invocationId,
            'status' => AiCallStatus::Ok,
            'units' => $units,
        ], $usage);
    }

    /**
     * Write the log row, priced at what it cost the platform; a call on the workspace's key cost nothing.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function write(AiCallKind $kind, Provider $provider, string $model, array $attributes, ?Usage $usage = null): void
    {
        try {
            $name = $provider->name();
            $ownKey = KeyRegistry::isOwnKey($name);
            $tokens = $usage instanceof Usage ? TokenUsage::fromSdk($usage) : new TokenUsage;
            $cost = $usage instanceof Usage
                ? $this->meter->providerCost([...$tokens->toArray(), 'provider' => $this->providerOf($name), 'model' => $model, 'own_key' => $ownKey])
                : ['usd' => 0.0, 'status' => $ownKey ? 'own_key' : 'none', 'version_id' => null];

            AiCallEvent::query()->create([
                'occurred_at' => now(),
                'workspace_id' => $this->context->get('workspace_id'),
                'user_id' => $this->context->get('user_id'),
                'call_id' => $this->context->get('call_id'),
                'run_id' => $this->context->get('run_id'),
                'subject_type' => $this->context->get('subject_type'),
                'subject_id' => $this->context->get('subject_id'),
                'trace_id' => $this->context->traceId(),
                'kind' => $kind,
                'provider' => $this->providerOf($name),
                'model' => $model,
                'own_key' => $ownKey,
                'ai_provider_credential_id' => $ownKey ? substr($name, strlen(KeyRegistry::PREFIX)) : null,
                'input_tokens' => $tokens->inputTokens,
                'cache_read_tokens' => $tokens->cacheReadInputTokens,
                'cache_write_tokens' => $tokens->cacheWriteInputTokens,
                'output_tokens' => $tokens->outputTokens,
                'reasoning_tokens' => $tokens->reasoningTokens,
                ...$attributes,
                'provider_cost_usd' => $cost['usd'],
                'price_status' => $cost['status'],
                'price_version_id' => $cost['version_id'],
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Get the provider a call ran on; a workspace key reads as its provider. */
    private function providerOf(string $name): string
    {
        return KeyRegistry::underlyingProvider($name) ?? $name;
    }

    /**
     * Describe a failure without any key in its message.
     *
     * @return array{error_class: string, error_message: string}
     */
    private function error(Throwable $exception): array
    {
        $message = (string) preg_replace('/\b(sk|pk|rk|key|token|Bearer)([-_ :=]+)[A-Za-z0-9._\-]{8,}/i', '$1$2[redacted]', $this->secrets->redact($exception->getMessage()));

        return ['error_class' => $exception::class, 'error_message' => Str::limit($message, 490)];
    }

    /** Get the feature an agent's calls count under. */
    private function featureFor(Agent $agent): string
    {
        $declared = $this->context->get('feature');

        if ($declared !== null) {
            return $declared;
        }

        if (preg_match('/^App\\\\Ai\\\\Agents\\\\([A-Za-z]+)\\\\/', $agent::class, $matches) === 1) {
            return self::FEATURES[$matches[1]] ?? Str::snake($matches[1]);
        }

        return Str::snake(class_basename($agent));
    }
}
