<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'typeform_get_response', category: 'typeform')]
class TypeformGetResponseNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Get Response';
    }

    public function description(): string
    {
        return 'Gets one response by its token, each answer next to its question.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id', 'response_id'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
                'response_id' => Field::text('Response token', 'The token or response_id of a response.', 'a1b2c3d4e5f6'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $form = $this->formId($config);
        $token = $this->requiredString($config, 'response_id', 'The response token');
        $found = (array) $this->typeform($context, $config, 'GET', "/forms/{$form}/responses", query: ['included_response_ids' => $token, 'page_size' => 1]);
        $response = data_get($found, 'items.0');

        if (! is_array($response)) {
            throw new RuntimeException("Typeform has no response \"{$token}\" on this form.");
        }

        return [...$this->shapeResponse(Cast::array($response), $this->questions($context, $config, $form)), 'form_id' => $form];
    }
}
