<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_email_estimate', category: 'zoho_books')]
class ZohoBooksEmailEstimateNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Email Estimate';
    }

    public function description(): string
    {
        return 'Emails an estimate to the customer, or to the addresses given.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['estimate_id'],
            'properties' => [
                ...$this->credentialFields(),
                'estimate_id' => Field::text('Estimate id', 'An id from a previous step (a long number).'),
                'to' => Field::advanced(Field::emails('Send to', 'Empty uses the customer contacts.')),
                'subject' => Field::advanced(Field::text('Subject')),
                'body' => Field::advanced(Field::textarea('Message')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'estimate_id', 'The estimate');
        $to = array_values(array_filter(array_map(fn (mixed $address): string => $this->email(['email' => $address]), is_array($config['to'] ?? null) ? $config['to'] : (preg_split('/[\s,;]+/', Cast::string($config['to'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []))));

        $this->books($context, $config, 'POST', "/estimates/{$id}/email", [], array_filter([
            'to_mail_ids' => $to ?: null,
            'subject' => filled($config['subject'] ?? null) ? Cast::string($config['subject']) : null,
            'body' => filled($config['body'] ?? null) ? Cast::string($config['body']) : null,
        ], fn (mixed $value): bool => $value !== null));

        return ['sent' => true, 'id' => $id, 'to' => $to];
    }
}
