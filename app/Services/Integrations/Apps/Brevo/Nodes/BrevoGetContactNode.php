<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_get_contact', category: 'brevo')]
class BrevoGetContactNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Get Contact';
    }

    public function description(): string
    {
        return 'Gets a contact by email or id, with their fields and lists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        return $this->shapeContact(Cast::array($this->brevo($context, $config, 'GET', $this->contactPath($config))));
    }
}
