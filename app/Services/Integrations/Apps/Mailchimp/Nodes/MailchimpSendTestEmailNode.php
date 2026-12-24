<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'mailchimp_send_test_email', category: 'mailchimp')]
class MailchimpSendTestEmailNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Send Test Email';
    }

    public function description(): string
    {
        return 'Sends a draft campaign to some addresses to check it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_id', 'emails'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_id' => $this->campaignField(),
                'emails' => Field::list('Send to', 'Up to 5 addresses.', 'me@acme.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->campaignId($config);
        $emails = array_map(fn (string $email): string => $this->email(['e' => $email], 'e'), $this->csv($config['emails'] ?? null));

        if ($emails === [] || count($emails) > 5) {
            throw new InvalidArgumentException('Send a test to between 1 and 5 addresses.');
        }

        $this->mailchimp($context, $config, 'POST', "/campaigns/{$id}/actions/test", ['test_emails' => $emails, 'send_type' => 'html']);

        return ['sent' => true, 'campaign_id' => $id, 'emails' => $emails];
    }
}
