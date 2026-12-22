<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\SendsToModel;
use App\Data\Ai\AiCallOutcome;
use App\Data\Ai\AiCallRequest;
use App\Data\Ai\SourcePreference;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Models\Ai\ModelCatalog;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Routing\SourceId;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Responses\AgentResponse;
use RuntimeException;

/**
 * What every single-turn AI step shares: picking its model, running the call through the AI call wrapper, and reading a JSON reply safely.
 *
 * The step's model is its own choice, else the workspace's default. The call
 * is logged but not charged here: the run bills each step by its usage.
 */
abstract class AiNode implements DeclaresEffect, DeclaresOutputSchema, Node, SendsToModel
{
    /** The longest text a step sends, so one runaway value can't become an enormous provider bill. */
    protected const int MAX_TEXT_CHARACTERS = 100000;

    private const string FEATURE = 'workflow_step';

    public function __construct(
        private readonly AiCalls $calls,
        private readonly WorkspaceModels $models,
    ) {}

    /**
     * Get the JSON object a model's reply holds, tolerating a code fence or a line of preamble.
     *
     * @return ?array<string, mixed>
     */
    public static function decodeJson(string $reply): ?array
    {
        $reply = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($reply)));
        $decoded = json_decode($reply, true);

        if (! is_array($decoded)) {
            $start = strpos($reply, '{');
            $end = strrpos($reply, '}');
            $decoded = $start !== false && $end !== false && $end > $start ? json_decode(substr($reply, $start, $end - $start + 1), true) : null;
        }

        return is_array($decoded) && ! array_is_list($decoded) ? array_filter($decoded, is_string(...), ARRAY_FILTER_USE_KEY) : null;
    }

    /** AI steps only read and produce data. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Get the model picker every AI step offers, and the old provider and model overrides older graphs still carry.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function modelFields(): array
    {
        return [
            'model_catalog_slug' => Field::dynamic('Model', 'ai.models', 'Leave empty to use the workspace default model.', allowCustom: false),
            'model_source' => Field::advanced(Field::dynamic('Runs on', 'ai.model_sources', "Leave empty to use the workspace's choice for this model.", dependsOn: ['model_catalog_slug'], allowCustom: false)),
            'model_source_strict' => Field::advanced(Field::boolean('Only this source', 'Fail instead of switching to another source when this one is unavailable.')),
            'provider' => Field::hidden('Legacy provider override; use Model instead.'),
            'model' => Field::hidden('Legacy model override; use Model instead.'),
        ];
    }

    /**
     * Make one model call.
     *
     * @param  array<string, mixed>  $config
     * @param  array<int, mixed>  $attachments  files the model reads with the prompt
     *
     * @return array{text: string, usage: array<string, mixed>}
     */
    protected function ask(NodeContext $context, array $config, string $instructions, string $prompt, array $attachments = []): array
    {
        $slug = $this->modelFor($context, $config);
        $legacyProvider = Cast::string($config['provider'] ?? null);
        $legacyModel = Cast::string($config['model'] ?? null);

        $outcome = $this->calls->run(
            $this->request($context, model: $slug, provider: $slug === null && $legacyProvider !== '' ? $legacyProvider : null, providerModel: $legacyModel !== '' ? $legacyModel : null, preference: $this->sourceFor($config, $slug)),
            fn (array $providers): AgentResponse => new AnonymousAgent($instructions, [], [])->prompt($prompt, $attachments, provider: $providers),
        );

        return ['text' => $outcome->result->text, 'usage' => $this->usage($outcome)];
    }

    /**
     * Make one model call whose reply is a JSON object.
     *
     * @param  array<string, mixed>  $config
     * @param  array<int, mixed>  $attachments
     *
     * @return array{data: array<string, mixed>, usage: array<string, mixed>}
     */
    protected function askJson(NodeContext $context, array $config, string $instructions, string $prompt, array $attachments = []): array
    {
        $reply = $this->ask($context, $config, $instructions."\n\nReply with a single JSON object and nothing else: no prose before or after it and no code fences.", $prompt, $attachments);
        $data = self::decodeJson($reply['text']);

        if ($data === null) {
            throw new RuntimeException('The AI did not return the structured answer this step needs. Run it again, or pick a different model.');
        }

        return ['data' => $data, 'usage' => $reply['usage']];
    }

    /**
     * Make an image, speech or transcription call on the platform's provider for it, or the workspace's key for that provider.
     *
     * @template TResult
     *
     * @param  string  $kind  images, audio or transcription, as config('ai.default_for_*') names them
     * @param  Closure(string): TResult  $call  given the provider name
     *
     * @return array{result: TResult, usage: array<string, mixed>}
     */
    protected function media(NodeContext $context, string $kind, Closure $call): array
    {
        $outcome = $this->calls->run(
            $this->request($context, provider: config()->string("ai.default_for_{$kind}")),
            fn (array $providers): mixed => $call((string) array_key_first($providers)),
        );

        return ['result' => $outcome->result, 'usage' => $this->usage($outcome)];
    }

    /**
     * Get a required text setting: trimmed, not empty, and within the size limit.
     *
     * @param  array<string, mixed>  $config
     */
    protected function requiredText(array $config, string $key, string $label): string
    {
        $value = $config[$key] ?? null;
        $text = trim(is_scalar($value) ? Cast::string($value) : (string) json_encode($value));

        if ($text === '') {
            throw new InvalidArgumentException("{$label} is empty, so there is nothing to send to the AI.");
        }

        if (mb_strlen($text) > static::MAX_TEXT_CHARACTERS) {
            throw new InvalidArgumentException("{$label} is too long (".number_format(mb_strlen($text)).' characters; the limit is '.number_format(static::MAX_TEXT_CHARACTERS).'). Shorten it or split it up.');
        }

        return $text;
    }

    /**
     * Get a list setting as clean strings: trimmed, without blanks or duplicates.
     *
     * @param  array<string, mixed>  $config
     *
     * @return list<string>
     */
    protected function cleanList(array $config, string $key): array
    {
        $items = is_array($config[$key] ?? null) ? $config[$key] : (preg_split('/[\r\n,]+/', Cast::string($config[$key] ?? '')) ?: []);

        return array_values(array_unique(array_filter(array_map(fn (mixed $item): string => trim(Cast::string($item)), $items), fn (string $item): bool => $item !== '')));
    }

    /**
     * Get the output field that reports a step's usage.
     *
     * @return array<string, string>
     */
    protected static function usageSchema(): array
    {
        return ['title' => 'Usage', 'description' => 'Tokens used and the model that answered.'];
    }

    /**
     * Get the usage a run bills the step by: the tokens, and the provider and model that answered.
     *
     * @param  AiCallOutcome<mixed>  $outcome
     *
     * @return array<string, mixed>
     */
    private function usage(AiCallOutcome $outcome): array
    {
        return [...$outcome->usage->toArray(), 'provider' => $outcome->provider, 'model' => $outcome->model, 'own_key' => $outcome->servedByOwnKey];
    }

    /** Describe the call for the wrapper. */
    private function request(NodeContext $context, ?string $model = null, ?string $provider = null, ?string $providerModel = null, ?SourcePreference $preference = null): AiCallRequest
    {
        return new AiCallRequest(
            Workspace::query()->findOrFail($context->workspaceId),
            self::FEATURE,
            userId: $context->userId,
            model: $model,
            provider: $provider,
            providerModel: $providerModel,
            charge: false,
            preference: $preference,
            runId: $context->runId,
        );
    }

    /**
     * Get the catalogue model the step runs: its own pick, else the workspace default unless an old override names a provider.
     *
     * @param  array<string, mixed>  $config
     */
    private function modelFor(NodeContext $context, array $config): ?string
    {
        $slug = Cast::string($config['model_catalog_slug'] ?? null);

        if ($slug === '') {
            return filled($config['provider'] ?? null) || filled($config['model'] ?? null) ? null : $this->models->default($context->workspaceId)?->slug;
        }

        if (ModelCatalog::query()->where('slug', $slug)->where('is_internal', true)->exists()) {
            throw new InvalidArgumentException("This step's model isn't available. Pick another model.");
        }

        return $slug;
    }

    /**
     * Get the step's own choice of source for its model; one that no longer names a source of the model is ignored.
     *
     * @param  array<string, mixed>  $config
     */
    private function sourceFor(array $config, ?string $slug): ?SourcePreference
    {
        $source = Cast::string($config['model_source'] ?? null);

        if ($source === '' || $slug === null) {
            return null;
        }

        $model = ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])->where('slug', $slug)->first();

        return $model === null ? null : SourceId::resolve($source, $model->routes, (bool) ($config['model_source_strict'] ?? false));
    }
}
