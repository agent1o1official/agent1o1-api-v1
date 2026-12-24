<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleForms\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_forms_get_form', category: 'google_forms')]
class GoogleFormsGetFormNode extends AbstractGoogleFormsNode
{
    public function name(): string
    {
        return 'Google Forms: Get Form';
    }

    public function description(): string
    {
        return 'Reads a form\'s title, link and questions.';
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
        $form = $this->fetchForm($context, $config);
        $questions = [];

        foreach ($this->questionTitles($form) as $id => $title) {
            $questions[] = ['question_id' => Cast::string($id), 'question' => $title];
        }

        return [
            'form_id' => $form['formId'] ?? $config['form_id'],
            'title' => data_get($form, 'info.title'),
            'description' => data_get($form, 'info.description'),
            'responder_url' => $form['responderUri'] ?? null,
            'questions' => $questions,
        ];
    }
}
