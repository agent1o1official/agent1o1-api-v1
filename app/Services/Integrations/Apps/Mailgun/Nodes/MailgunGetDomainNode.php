<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailgun_get_domain', category: 'mailgun')]
class MailgunGetDomainNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Get Domain';
    }

    public function description(): string
    {
        return 'Reads a sending domain with the DNS records it needs and whether each is valid.';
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
                'domain' => Field::advanced(Field::text('Domain', 'Another domain of the account. Empty uses the connection\'s.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $found = (array) $this->mailgun($context, $config, 'GET', '/v4/domains/'.$this->domain($context, $config));
        $domain = (array) ($found['domain'] ?? []);
        $records = fn (string $key): array => array_values(array_map(fn (array $record): array => ['type' => $record['record_type'] ?? null, 'name' => $record['name'] ?? null, 'value' => $record['value'] ?? null, 'valid' => $record['valid'] ?? null], array_filter((array) ($found[$key] ?? []), is_array(...))));

        return ['name' => $domain['name'] ?? null, 'state' => $domain['state'] ?? null, 'type' => $domain['type'] ?? null, 'created_at' => $domain['created_at'] ?? null, 'sending_records' => $records('sending_dns_records'), 'receiving_records' => $records('receiving_dns_records')];
    }
}
