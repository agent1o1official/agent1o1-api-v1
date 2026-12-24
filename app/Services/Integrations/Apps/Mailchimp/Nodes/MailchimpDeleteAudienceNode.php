<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_delete_audience', category: 'mailchimp')]
class MailchimpDeleteAudienceNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Delete Audience';
    }

    public function description(): string
    {
        return 'Deletes an audience and all its members. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->listId($config);

        $this->mailchimp($context, $config, 'DELETE', "/lists/{$id}");

        return ['deleted' => true, 'list_id' => $id];
    }
}
