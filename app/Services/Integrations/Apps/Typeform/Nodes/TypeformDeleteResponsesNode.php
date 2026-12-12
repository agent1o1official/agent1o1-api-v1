<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'typeform_delete_responses', category: 'typeform')]
class TypeformDeleteResponsesNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Delete Responses';
    }

    public function description(): string
    {
        return 'Deletes responses from a form by their tokens (up to 1000). This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id', 'response_ids'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
                'response_ids' => Field::list('Response tokens', 'Up to 1000.', 'a1b2c3d4e5f6'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $form = $this->formId($config);
        $ids = $config['response_ids'] ?? [];
        $ids = array_values(array_unique(array_filter(array_map(trim(...), is_array($ids) ? Cast::strings($ids) : explode(',', Cast::string($ids))))));

        if ($ids === [] || count($ids) > 1000) {
            throw new InvalidArgumentException('Give between 1 and 1000 response tokens.');
        }

        $this->typeform($context, $config, 'DELETE', "/forms/{$form}/responses", query: ['included_response_ids' => implode(',', $ids)]);

        return ['deleted' => true, 'form_id' => $form, 'count' => count($ids)];
    }
}
