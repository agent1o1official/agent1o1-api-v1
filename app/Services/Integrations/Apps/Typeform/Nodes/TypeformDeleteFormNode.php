<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_delete_form', category: 'typeform')]
class TypeformDeleteFormNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Delete Form';
    }

    public function description(): string
    {
        return 'Deletes a form and all its responses. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $this->typeform($context, $config, 'DELETE', "/forms/{$id}");

        return ['deleted' => true, 'form_id' => $id];
    }
}
