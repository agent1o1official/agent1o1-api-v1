<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Contracts\Runtime\AsksPerson;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Services\Approvals\ApprovalForm;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Ask the person in the chat a question and wait: free text, a choice, or a small form. */
final readonly class AskUserTool implements AsksPerson, Tool
{
    public const string NAME = 'ask_user';

    private const string OTHER = 'other';

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Asks the person a question and waits for their answer. Use it when you can\'t go on well without something only they know, or when a wrong guess would be costly. Give `options` when there are a few likely answers (with `multiple` when several can apply), or `fields` for a small form when you need several values at once. Ask one clear thing at a time, never what you can look up or were already told, and don\'t repeat the question in your reply: it is shown to them as a card.';
    }

    /** Execute the tool; the answer comes through answered(). */
    public function handle(Request $request): string
    {
        return 'The question is waiting for their answer.';
    }

    /**
     * Asking holds the conversation, whatever the agent may do on its own.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Show the question with the form that answers it.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview(title: Str::limit(Cast::string($arguments['question'] ?? '') ?: 'The agent has a question', 290), form: ['fields' => $this->fields($arguments)]);
    }

    /**
     * Put the answers into words, by their labels.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $answers
     */
    public function answered(array $arguments, array $answers): string
    {
        $labels = array_column($this->fields($arguments), 'label', 'key');
        $lines = [];

        foreach ($answers as $key => $answer) {
            $answer = is_array($answer) ? implode(', ', Cast::strings($answer)) : $answer;

            if ($answer !== null && $answer !== '') {
                $lines[] = (count($labels) === 1 ? '' : ($labels[$key] ?? $key).': ').(is_bool($answer) ? ($answer ? 'yes' : 'no') : Cast::string($answer));
            }
        }

        return $lines === [] ? 'They left it blank.' : implode("\n", $lines);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'question' => $schema->string()->required(),
            'options' => $schema->array()->items($schema->string())->description('Likely answers to pick one of.'),
            'multiple' => $schema->boolean()->description('With options: let them pick several.'),
            'allow_other' => $schema->boolean()->description('With options: also let them type their own answer.'),
            'fields' => $schema->array()->items($schema->object([
                'key' => $schema->string()->required()->description('A short snake_case name.'),
                'label' => $schema->string()->required(),
                'type' => $schema->string()->enum(ApprovalForm::TYPES),
                'required' => $schema->boolean(),
                'options' => $schema->array()->items($schema->string())->description('For a select or multiselect.'),
            ]))->description('A small form, instead of options.'),
        ];
    }

    /**
     * Get the form's fields: those given, a choice, or one free answer.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return list<array{key: string, label: string, type: string, required: bool, options: list<string>, help: ?string, default: mixed}>
     */
    private function fields(array $arguments): array
    {
        $given = ApprovalForm::fields(['fields' => Cast::rows($arguments['fields'] ?? [])]);

        if ($given !== []) {
            return $given;
        }

        $options = array_values(array_unique(array_filter(Cast::strings(is_array($arguments['options'] ?? null) ? $arguments['options'] : []))));

        if ($options === []) {
            return ApprovalForm::fields(['fields' => [['key' => 'answer', 'label' => 'Your answer', 'type' => 'textarea', 'required' => true]]]);
        }

        $other = ($arguments['allow_other'] ?? false) === true;

        return ApprovalForm::fields(['fields' => [
            ['key' => 'answer', 'label' => 'Your answer', 'type' => ($arguments['multiple'] ?? false) === true ? 'multiselect' : 'select', 'required' => ! $other, 'options' => $options],
            ...($other ? [['key' => self::OTHER, 'label' => 'Something else', 'type' => 'text', 'required' => false]] : []),
        ]]);
    }
}
