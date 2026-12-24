<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_delete_webhook', category: 'typeform')]
class TypeformDeleteWebhookNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Delete Webhook';
    }

    public function description(): string
    {
        return 'Removes a webhook from a form by its tag.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['form_id', 'tag'],
            'properties' => [
                ...$this->credentialFields(),
                'form_id' => $this->formField(),
                'tag' => Field::text('Tag', 'The webhook\'s tag.', 'crm-sync'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $form = $this->formId($config);
        $tag = $this->requiredString($config, 'tag', 'The tag');

        $this->typeform($context, $config, 'DELETE', "/forms/{$form}/webhooks/".rawurlencode($tag));

        return ['deleted' => true, 'form_id' => $form, 'tag' => $tag];
    }
}
