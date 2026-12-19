<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_verify_domain', category: 'resend')]
class ResendVerifyDomainNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Verify Domain';
    }

    public function description(): string
    {
        return 'Asks Resend to check a domain\'s DNS records again.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['domain_id'],
            'properties' => [
                ...$this->credentialFields(),
                'domain_id' => Field::dynamic('Domain', 'resend.domains', null, 'example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->resend($context, $config, 'POST', '/domains/'.$this->pathPart($config, 'domain_id', 'The domain').'/verify');

        return ['verification_started' => true, 'domain_id' => trim(Cast::string($config['domain_id']))];
    }
}
