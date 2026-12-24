<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleForms\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsGoogleJsonApi;
use App\Services\Integrations\Nodes\Field;

/**
 * Shared request handling and response shaping for the Google Forms node
 * family.
 */
abstract class AbstractGoogleFormsNode implements DeclaresEffect, Node
{
    use CallsGoogleJsonApi;

    protected function baseUrl(): string
    {
        return 'https://forms.googleapis.com/v1';
    }

    protected function appName(): string
    {
        return 'Google Forms';
    }

    /**
     * @return array<string, mixed>
     */
    protected function formField(): array
    {
        return Field::dynamic('Form', 'google_forms.forms', 'Pick a form, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp');
    }

    /**
     * `/forms/{id}`, with the ID URL-encoded.
     *
     * @param  array<string, mixed>  $config
     */
    protected function formPath(array $config): string
    {
        return '/forms/'.rawurlencode(Cast::string($config['form_id']));
    }

    /**
     * Question ID => question text, for every question item in a form.
     *
     * @param  array<string, mixed>  $form
     *
     * @return array<string, string>
     */
    protected function questionTitles(array $form): array
    {
        $titles = [];

        foreach ((array) ($form['items'] ?? []) as $item) {
            $title = Cast::string(data_get($item, 'title') ?? '');

            if (data_get($item, 'questionItem.question.questionId') !== null) {
                $titles[Cast::string(data_get($item, 'questionItem.question.questionId'))] = $title;
            }

            foreach (Cast::rows(data_get($item, 'questionGroupItem.questions')) as $question) {
                if (isset($question['questionId'])) {
                    $titles[Cast::string(data_get($question, 'questionId'))] = trim($title.' '.Cast::string(data_get($question, 'rowQuestion.title') ?? ''));
                }
            }
        }

        return $titles;
    }

    /**
     * A response in the flat shape both nodes return: its ids and times, the
     * answers in order, and the same answers keyed by question text.
     *
     * @param  array<string, mixed>  $response
     * @param  array<string, string>  $titles  question ID => text
     *
     * @return array<string, mixed>
     */
    protected function response(array $response, array $titles): array
    {
        $answers = [];
        $byQuestion = [];

        foreach ((array) ($response['answers'] ?? []) as $questionId => $answer) {
            $values = array_map(fn (array $value): string => Cast::string(data_get($value, 'value') ?? ''), Cast::rows(data_get($answer, 'textAnswers.answers') ?? []));
            $files = array_map(fn (array $file): string => Cast::string(data_get($file, 'fileId') ?? ''), Cast::rows(data_get($answer, 'fileUploadAnswers.answers') ?? []));
            $value = implode(', ', array_filter([...$values, ...$files], fn (string $part): bool => $part !== ''));
            $question = $titles[$questionId] ?? Cast::string($questionId);

            $answers[] = ['question_id' => Cast::string($questionId), 'question' => $question, 'value' => $value];

            // Two questions can share a title: keep both rather than overwrite.
            $key = array_key_exists($question, $byQuestion) ? "{$question} ({$questionId})" : $question;
            $byQuestion[$key] = $value;
        }

        return [
            'response_id' => $response['responseId'] ?? null,
            'created_at' => $response['createTime'] ?? null,
            'submitted_at' => $response['lastSubmittedTime'] ?? null,
            'respondent_email' => $response['respondentEmail'] ?? null,
            'answers' => $answers,
            'answers_by_question' => $byQuestion,
        ];
    }

    /**
     * The form's questions, for the form's own title and the question map.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    protected function fetchForm(NodeContext $context, array $config): array
    {
        return $this->get($context, $this->formPath($config), $config);
    }
}
