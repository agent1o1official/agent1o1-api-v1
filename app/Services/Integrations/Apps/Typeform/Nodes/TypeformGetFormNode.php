<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_get_form', category: 'typeform')]
class TypeformGetFormNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Get Form';
    }

    public function description(): string
    {
        return 'Gets a form: its title, link, settings and every question with its id and ref.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->formId($config);
        $form = (array) $this->typeform($context, $config, 'GET', "/forms/{$id}");
        $questions = $this->questions($context, $config, $id);

        return [
            ...$this->shapeForm(Cast::array($form)),
            'questions' => array_map(fn (string $fieldId, array $question): array => ['field_id' => $fieldId, ...$question], array_keys($questions), $questions),
            'question_count' => count($questions),
            'welcome_screens' => count((array) ($form['welcome_screens'] ?? [])),
            'thank_you_screens' => count((array) ($form['thankyou_screens'] ?? [])),
            'hidden_fields' => array_values((array) ($form['hidden'] ?? [])),
        ];
    }
}
