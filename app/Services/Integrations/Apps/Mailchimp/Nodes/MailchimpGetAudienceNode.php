<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_get_audience', category: 'mailchimp')]
class MailchimpGetAudienceNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Get Audience';
    }

    public function description(): string
    {
        return 'Gets one audience: its counts, rates and sender defaults.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        return $this->shapeList(Cast::array($this->mailchimp($context, $config, 'GET', '/lists/'.$this->listId($config))));
    }
}
