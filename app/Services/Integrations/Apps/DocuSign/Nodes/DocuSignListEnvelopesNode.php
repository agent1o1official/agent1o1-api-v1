<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DocuSign\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'docusign_list_envelopes', category: 'docusign')]
class DocuSignListEnvelopesNode extends AbstractDocuSignNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    private const int TRIGGER_WINDOW_DAYS = 30;

    public function name(): string
    {
        return 'DocuSign: List Envelopes';
    }

    public function description(): string
    {
        return 'Lists documents sent for signature, newest first, by status and date. As a trigger it starts the flow when one is signed.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->accountFields(),
                'status' => Field::select('Status', ['any' => 'Any', 'completed' => 'Completed (all signed)', 'sent' => 'Sent', 'delivered' => 'Delivered', 'declined' => 'Declined', 'voided' => 'Voided', 'created' => 'Draft'], null, 'completed'),
                'since' => Field::datetime('Changed since', 'Leave empty for the last 30 days.'),
                'search' => Field::advanced(Field::text('Search', 'Words in the subject or a signer’s name or email.')),
                'limit' => Field::integer('Most envelopes', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = Cast::string($config['status'] ?? 'completed');
        $since = filled($config['since'] ?? null) ? $config['since'] : now()->subDays(self::TRIGGER_WINDOW_DAYS)->toIso8601String();

        $body = $this->call($context, $config, 'GET', $this->root($context, $config).'/envelopes', query: [
            'from_date' => $since,
            'status' => $status !== 'any' ? $status : null,
            'search_text' => filled($config['search'] ?? null) ? trim(Cast::string($config['search'])) : null,
            'count' => max(1, min(100, Cast::int($config['limit'] ?? 25))),
            'order' => 'desc',
            'order_by' => 'last_modified',
            'include' => 'recipients',
        ]);

        $envelopes = array_map(fn (mixed $envelope): array => $this->shapeEnvelope(Cast::array($envelope)), (array) ($body['envelopes'] ?? []));

        return ['envelopes' => $envelopes, 'count' => count($envelopes)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'envelopes' => ['title' => 'Envelopes', 'description' => 'Each: envelope_id, status, subject, sent_at, completed_at and signers.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'envelopes';
    }

    public function triggerItemId(array $item): string
    {
        return Cast::string($item['envelope_id'] ?? '');
    }

    public function triggerName(): string
    {
        return 'DocuSign: Document signed';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a document sent through DocuSign has been signed by everyone (or reaches the status you choose).';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'since' => now()->subDays(self::TRIGGER_WINDOW_DAYS)->toIso8601String(), 'limit' => 100];
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
