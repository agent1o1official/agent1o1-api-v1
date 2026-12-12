<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_verify_domain', category: 'mailgun')]
class MailgunVerifyDomainNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Verify Domain';
    }

    public function description(): string
    {
        return 'Asks Mailgun to check the domain\'s DNS records again.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'domain' => Field::advanced(Field::text('Domain', 'Another domain of the account. Empty uses the connection\'s.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $found = (array) $this->mailgun($context, $config, 'PUT', '/v4/domains/'.$this->domain($context, $config).'/verify', []);

        return ['state' => data_get($found, 'domain.state'), 'verified' => data_get($found, 'domain.state') === 'active'];
    }
}
