<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Actions\Billing\DeductCredits;
use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\SendsToModel;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Integrations\NodeContext;
use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\NodeBinding;
use App\Enums\Integrations\ActionEffect;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Secrets\SecretRedactor;
use App\Services\Integrations\Secrets\SecretResolver;
use App\Services\Integrations\Templates\TemplateResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Throwable;

/**
 * An integration step as a tool: the model sets only the fields the host exposed, and the member's fixed settings always win and are never shown to it.
 *
 * Fixed settings may reference stored secrets, which are resolved and then
 * scrubbed from the output; what the model sets is never templated. The output
 * is marked untrusted. The step's own cost is charged on the tool call.
 *
 * When a fixed setting uses a secret, the model may set only content fields,
 * so it can't choose where the secret goes.
 */
final readonly class NodeTool implements ActsWithEffect, Tool
{
    /** How the result of a step that failed starts. */
    public const string FAILED = 'The step failed:';

    /** The only fields the model may set beside a secret: an allow-list, so a destination field nobody thought of stays closed. */
    private const array CONTENT_FIELDS = ['body', 'body_html', 'html', 'text', 'message', 'content', 'subject', 'title', 'description', 'summary', 'caption', 'comment', 'note', 'notes'];

    public function __construct(
        private Node $node,
        private NodeBinding $binding,
        private Turn $turn,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return $this->binding->type;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "{$this->node->name()}: {$this->node->description()}";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->turn->session;
        $config = $this->effective($request->all());
        // Only the fixed settings are templated, or the model could name any secret and send it wherever it likes.
        $secrets = resolve(SecretResolver::class)->forConfig($session->workspace_id, $this->binding->config);

        try {
            $secrets->assertComplete();

            if ($this->node instanceof SendsToModel && $secrets->sensitiveKeys !== []) {
                throw new RuntimeException(SendsToModel::REFUSAL);
            }

            $fixed = Cast::array(resolve(TemplateResolver::class)->resolve($this->binding->config, $secrets->context()));
            $output = $this->node->execute(new NodeContext($session->workspace_id, $session->user_id), [...$config, ...$fixed]);
        } catch (Throwable $exception) {
            return self::FAILED.' '.resolve(SecretRedactor::class)->redactString($exception->getMessage(), $secrets->sensitiveValues());
        }

        $output = resolve(SecretRedactor::class)->redact($output, $secrets->sensitiveValues());
        $this->charge(Cast::array($output), $request->toolCallId());

        return UntrustedContent::wrap("tool:{$this->binding->type}", json_encode($output, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}');
    }

    /**
     * Get what a call changes: the step's own declaration, else that it writes.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return $this->node instanceof DeclaresEffect ? $this->node->effect($this->effective($arguments)) : ActionEffect::Write;
    }

    /**
     * Describe a call for the person deciding on it, without the fixed settings.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $settable = array_intersect_key($arguments, array_flip($this->settableKeys()));

        return new ActionPreview(title: $this->node->name(), summary: $this->node->description(), contentPreview: json_encode($settable, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: null);
    }

    /**
     * Get the schema of the fields the model may set.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $config = $this->node->configSchema();
        $properties = Cast::array($config['properties'] ?? []);
        $required = Cast::strings($config['required'] ?? []);
        $fields = [];

        foreach ($this->settableKeys() as $key) {
            $type = $this->type(Cast::array($properties[$key] ?? []), $schema);
            $fields[$key] = in_array($key, $required, true) ? $type->required() : $type;
        }

        return $fields;
    }

    /**
     * Keep the model's settable fields, then lay the fixed settings over them.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array<string, mixed>
     */
    private function effective(array $arguments): array
    {
        return [...array_intersect_key($arguments, array_flip($this->settableKeys())), ...$this->binding->config];
    }

    /**
     * Get the fields the model may set: exposed, not fixed, and only content beside a secret.
     *
     * @return list<string>
     */
    private function settableKeys(): array
    {
        $properties = array_keys(Cast::array($this->node->configSchema()['properties'] ?? []));
        $exposed = $this->binding->exposedFields ?? $properties;

        $settable = array_values(array_diff(array_intersect($properties, $exposed), array_keys($this->binding->config)));

        return resolve(SecretResolver::class)->usesSecret($this->turn->session->workspace_id, $this->binding->config)
            ? array_values(array_intersect($settable, self::CONTENT_FIELDS))
            : $settable;
    }

    /**
     * Turn a config field's JSON schema into a tool parameter type.
     *
     * @param  array<string, mixed>  $property
     */
    private function type(array $property, JsonSchema $schema): Type
    {
        $type = match ($property['type'] ?? null) {
            'object' => $schema->object($this->objectTypes($property, $schema)),
            'array' => $schema->array()->items(isset($property['items']) ? $this->type(Cast::array($property['items']), $schema) : $schema->string()),
            'integer' => $schema->integer(),
            'number' => $schema->number(),
            'boolean' => $schema->boolean(),
            default => $schema->string(),
        };

        if (isset($property['enum']) && is_array($property['enum'])) {
            $type = $type->enum(array_values($property['enum']));
        }

        $description = implode(': ', array_filter([Cast::string($property['title'] ?? null), Cast::string($property['description'] ?? null)]));

        return $description === '' ? $type : $type->description($description);
    }

    /**
     * Turn an object field's properties into tool parameter types, keeping which of them it requires.
     *
     * @param  array<string, mixed>  $property
     *
     * @return array<string, Type>
     */
    private function objectTypes(array $property, JsonSchema $schema): array
    {
        $required = Cast::strings($property['required'] ?? []);
        $types = [];

        foreach (Cast::array($property['properties'] ?? []) as $key => $nested) {
            $type = $this->type(Cast::array($nested), $schema);
            $types[(string) $key] = in_array((string) $key, $required, true) ? $type->required() : $type;
        }

        return $types;
    }

    /**
     * Charge what the step itself cost, on its tool call.
     *
     * @param  array<string, mixed>  $output
     */
    private function charge(array $output, ?string $toolCallId): void
    {
        $call = $toolCallId === null ? null : $this->turn->toolCalls()->where('tool_call_id', $toolCallId)->first();
        /** @var ?array<string, mixed> $usage */
        $usage = is_array($output['usage'] ?? null) ? $output['usage'] : null;
        $credits = resolve(CreditMeter::class)->nodeRun($this->binding->type, $usage);

        if ($call !== null && $credits > 0) {
            resolve(DeductCredits::class)->handle($this->turn->session->workspace, $credits, $call, "Tool {$this->binding->type}");
        }
    }
}
