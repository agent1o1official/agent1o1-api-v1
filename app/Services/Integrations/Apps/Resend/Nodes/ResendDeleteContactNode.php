<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_delete_contact', category: 'resend')]
class ResendDeleteContactNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Delete Contact';
    }

    public function description(): string
    {
        return 'Removes a contact from an audience. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['audience_id', 'contact'],
            'properties' => [
                ...$this->credentialFields(),
                'audience_id' => $this->audienceField(),
                'contact' => Field::text('Contact', 'Their email address or Resend id.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->resend($context, $config, 'DELETE', '/audiences/'.$this->pathPart($config, 'audience_id', 'The audience').'/contacts/'.$this->pathPart($config, 'contact', 'The contact'));

        return ['deleted' => true, 'contact' => trim(Cast::string($config['contact']))];
    }
}
