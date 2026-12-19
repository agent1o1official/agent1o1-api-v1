<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_get_auto_reply', category: 'outlook')]
class OutlookGetAutoReplyNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Get Automatic Replies';
    }

    public function description(): string
    {
        return 'Reads the out-of-office setting: whether it is on, its schedule and its messages.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $setting = $this->get($context, '/me/mailboxSettings/automaticRepliesSetting', $config);

        return ['status' => $setting['status'] ?? null, 'external_audience' => $setting['externalAudience'] ?? null, 'internal_message' => $setting['internalReplyMessage'] ?? null, 'external_message' => $setting['externalReplyMessage'] ?? null, 'starts_at' => data_get($setting, 'scheduledStartDateTime.dateTime'), 'ends_at' => data_get($setting, 'scheduledEndDateTime.dateTime')];
    }
}
