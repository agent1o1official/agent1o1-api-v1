<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

/**
 * The "Ask AI" node: a provider-agnostic single-turn LLM call routed
 * through `laravel/ai`'s own provider abstraction (see docs/NODES_CATALOG.md's
 * "AI nodes" section). The open-ended one: for a recurring job, the
 * classify, extract, summarize, translate, rewrite, sentiment and score nodes
 * are tuned for it and return structured fields.
 */
#[AsNode(type: 'ask_ai', category: 'ai-automation', icon: 'ai-chat-02')]
class AskAiNode extends AiNode
{
    public function name(): string
    {
        return 'Ask AI';
    }

    public function description(): string
    {
        return 'Prompts an LLM with a single-turn, provider-agnostic call and returns the reply text.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['prompt'],
            'properties' => [
                'model_catalog_slug' => $this->modelFields()['model_catalog_slug'],
                'model_source' => $this->modelFields()['model_source'],
                'model_source_strict' => $this->modelFields()['model_source_strict'],
                'instructions' => Field::advanced(Field::textarea('Instructions', 'How the AI should behave (system prompt).', 'You are a helpful assistant.')),
                'prompt' => Field::textarea('Prompt', 'What to ask. Use {{templates}} to include data from earlier steps.'),
                'response_format' => Field::advanced(Field::select('Reply as', ['text' => 'Text', 'json' => 'JSON object'], 'Pick JSON to get the reply as fields later steps can use, such as {{ nodes.ask.json.email }}. Describe the fields you want in the prompt.', 'text')),
                'provider' => $this->modelFields()['provider'],
                'model' => $this->modelFields()['model'],
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => ['title' => 'Reply', 'description' => 'The AI’s reply as text.'],
                'json' => ['title' => 'Reply as JSON', 'description' => 'The reply as fields. Only when “Reply as” is JSON object.'],
                'usage' => self::usageSchema(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $prompt = $this->requiredText($config, 'prompt', 'The prompt');
        $instructions = Cast::string($config['instructions'] ?? null) ?: 'You are a helpful assistant.';

        if (($config['response_format'] ?? 'text') !== 'json') {
            return $this->ask($context, $config, $instructions, $prompt);
        }

        $reply = $this->ask($context, $config, $instructions."\n\nReply with a single JSON object and nothing else: no prose and no code fences.", $prompt);
        $json = self::decodeJson($reply['text']);

        if ($json === null) {
            throw new RuntimeException('The AI did not reply with a JSON object. Describe the fields you want more clearly in the prompt, or switch “Reply as” back to Text.');
        }

        return ['text' => $reply['text'], 'json' => $json, 'usage' => $reply['usage']];
    }
}
