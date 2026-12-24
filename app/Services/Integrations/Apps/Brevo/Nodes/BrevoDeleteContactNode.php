<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_delete_contact', category: 'brevo')]
class BrevoDeleteContactNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Delete Contact';
    }

    public function description(): string
    {
        return 'Deletes a contact and their history. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['contact'],
            'properties' => [
                ...$this->credentialFields(),
                'contact' => $this->contactField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $path = $this->contactPath($config);

        $this->brevo($context, $config, 'DELETE', $path);

        return ['deleted' => true, 'contact' => trim(Cast::string($config['contact']))];
    }
}
