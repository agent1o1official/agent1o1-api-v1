<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleForms\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_forms_delete_item', category: 'google_forms')]
class GoogleFormsDeleteItemNode extends AbstractGoogleFormsNode
{
    public function name(): string
    {
        return 'Google Forms: Delete Question';
    }

    public function description(): string
    {
        return 'Removes a question (or section) from a form, found by its title, item id or question id. Answers already given to it stay in the responses.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id', 'item'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
                'item' => Field::text('Question', 'Its exact title, item id or question id.', 'What did you like most?'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $wanted = trim(Cast::string($config['item'] ?? ''));

        if ($wanted === '') {
            throw new InvalidArgumentException('The question to delete is required.');
        }

        $items = Cast::rows($this->fetchForm($context, $config)['items'] ?? []);
        $matches = array_keys(array_filter($items, fn (array $item): bool => in_array($wanted, [Cast::string(data_get($item, 'itemId') ?? ''), Cast::string(data_get($item, 'title') ?? ''), Cast::string(data_get($item, 'questionItem.question.questionId') ?? '')], true)));

        if ($matches === []) {
            throw new InvalidArgumentException("No question matches \"{$wanted}\" in this form.");
        }

        if (count($matches) > 1) {
            throw new InvalidArgumentException("More than one question matches \"{$wanted}\": use its item id.");
        }

        $this->post($context, $this->formPath($config).':batchUpdate', $config, ['requests' => [['deleteItem' => ['location' => ['index' => $matches[0]]]]]]);

        return ['deleted' => true, 'form_id' => Cast::string(data_get($config, 'form_id')), 'title' => $items[$matches[0]]['title'] ?? null, 'position' => $matches[0]];
    }
}
