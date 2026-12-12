<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_delete_audience', category: 'resend')]
class ResendDeleteAudienceNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Delete Audience';
    }

    public function description(): string
    {
        return 'Deletes an audience and the contacts in it. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['audience_id'],
            'properties' => [
                ...$this->credentialFields(),
                'audience_id' => $this->audienceField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->pathPart($config, 'audience_id', 'The audience');

        $this->resend($context, $config, 'DELETE', "/audiences/{$id}");

        return ['deleted' => true, 'audience_id' => trim(Cast::string($config['audience_id']))];
    }
}
