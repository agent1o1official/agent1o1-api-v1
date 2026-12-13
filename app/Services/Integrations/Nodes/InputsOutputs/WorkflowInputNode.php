<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\InputsOutputs;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Integrations\InterfaceFieldType;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

/** Asks for a value when the workflow runs and hands it to later steps. */
#[AsNode(type: 'workflow_input', category: 'inputs-outputs', icon: 'login-square-01')]
final class WorkflowInputNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    public const string TYPE = 'workflow_input';

    /**
     * Get the value an Input step with these settings takes from the run input, falling back to its default.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $input
     */
    public static function valueFor(array $config, array $input): mixed
    {
        $name = trim(Cast::string($config['name'] ?? ''));
        $value = $name !== '' && array_key_exists($name, $input) ? $input[$name] : null;

        if ($value === null || $value === '') {
            $value = $config['default'] ?? null;
        }

        return self::typeOf($config)->coerce($value);
    }

    /**
     * Get the field type an Input step asks for.
     *
     * @param  array<string, mixed>  $config
     */
    public static function typeOf(array $config): InterfaceFieldType
    {
        return InterfaceFieldType::tryFrom(Cast::string($config['input_type'] ?? '')) ?? InterfaceFieldType::String;
    }

    /** Get the node's name. */
    public function name(): string
    {
        return 'Input';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Asks for a value when the workflow runs and passes it to later steps.';
    }

    /** Reading the run input changes nothing outside the app. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                'name' => Field::text('Name', 'The field on the run form, and the key an API call sends it under. Letters, numbers and underscores.', 'topic'),
                'input_type' => Field::select('Type', ['string' => 'Short text', 'text' => 'Long text', 'number' => 'Number', 'boolean' => 'Yes / No', 'select' => 'Dropdown', 'json' => 'JSON'], default: 'string'),
                'required' => Field::boolean('Required', "A run can't start without it."),
                'default' => Field::text('Default value', "Used when a run doesn't provide this input."),
                'options' => Field::advanced(Field::list('Dropdown choices', 'The choices offered when the type is Dropdown.')),
                'label' => Field::advanced(Field::text('Label', 'Shown on the run form instead of the name.')),
                'description' => Field::advanced(Field::text('Help text', 'Shown under the field on the run form.')),
            ],
        ];
    }

    /**
     * Describe what later steps can read.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['value' => ['title' => 'Value', 'description' => 'What was entered for this input.']]];
    }

    /** Hand on the value the run was given, refusing a missing required one. */
    public function execute(NodeContext $context, array $config): array
    {
        $value = self::valueFor($config, Cast::array($context->input['input'] ?? []));

        if ($value === null && ($config['required'] ?? false) === true) {
            throw new RuntimeException('The run is missing the required input "'.Cast::string($config['name'] ?? '').'".');
        }

        return ['value' => $value];
    }
}
