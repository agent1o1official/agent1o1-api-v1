<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleForms\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_forms_create_form', category: 'google_forms')]
class GoogleFormsCreateFormNode extends AbstractGoogleFormsNode
{
    public function name(): string
    {
        return 'Google Forms: Create Form';
    }

    public function description(): string
    {
        return 'Creates a form with short-answer or paragraph questions.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('Title', 'Shown to people filling in the form.', 'Customer feedback'),
                'description' => Field::textarea('Description'),
                'questions' => Field::list('Questions', 'One question per row. Each becomes a short-answer question.', 'What did you like most?'),
                'paragraph_questions' => Field::boolean('Use paragraph answers', 'Let people write longer answers.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $title = Cast::string($config['title']);

        // A new form takes only its title; everything else goes in a second request.
        $form = $this->post($context, '/forms', $config, ['info' => ['title' => $title, 'documentTitle' => $title]]);
        $formId = rawurlencode(Cast::string($form['formId']));

        $requests = [];
        $description = trim(Cast::string($config['description'] ?? ''));

        if ($description !== '') {
            $requests[] = ['updateFormInfo' => ['info' => ['description' => $description], 'updateMask' => 'description']];
        }

        $questions = array_values(array_filter(array_map(fn (mixed $question): string => trim(Cast::string($question)), (array) ($config['questions'] ?? []))));

        foreach ($questions as $index => $question) {
            $requests[] = ['createItem' => [
                'item' => [
                    'title' => $question,
                    'questionItem' => ['question' => ['textQuestion' => ['paragraph' => (bool) ($config['paragraph_questions'] ?? false)]]],
                ],
                'location' => ['index' => $index],
            ]];
        }

        if ($requests !== []) {
            $this->post($context, "/forms/{$formId}:batchUpdate", $config, ['requests' => $requests]);
        }

        return [
            'form_id' => $form['formId'],
            'title' => data_get($form, 'info.title') ?? $title,
            'responder_url' => $form['responderUri'] ?? null,
            'edit_url' => 'https://docs.google.com/forms/d/'.Cast::string($form['formId']).'/edit',
            'question_count' => count($questions),
        ];
    }
}
