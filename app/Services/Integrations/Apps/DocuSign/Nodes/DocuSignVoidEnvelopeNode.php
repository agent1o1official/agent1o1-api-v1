<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DocuSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'docusign_void_envelope', category: 'docusign')]
class DocuSignVoidEnvelopeNode extends AbstractDocuSignNode
{
    public function name(): string
    {
        return 'DocuSign: Void Envelope';
    }

    public function description(): string
    {
        return 'Cancels a document that has been sent but not fully signed, telling the signers why.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['envelope_id', 'reason'],
            'properties' => [
                ...$this->accountFields(),
                'envelope_id' => Field::text('Envelope ID', null, 'a1b2c3d4-0000-0000-0000-000000000000'),
                'reason' => Field::text('Reason', 'Shown to the signers.', 'The terms changed; a new agreement will follow.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->envelopeId($config);
        $reason = trim(Cast::string($config['reason'] ?? ''));

        if ($reason === '') {
            throw new InvalidArgumentException('Give a reason; the signers are shown it.');
        }

        $this->call($context, $config, 'PUT', $this->root($context, $config)."/envelopes/{$id}", ['status' => 'voided', 'voidedReason' => mb_substr($reason, 0, 200)]);

        return ['envelope_id' => $id, 'status' => 'voided', 'voided' => true];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'envelope_id' => ['title' => 'Envelope ID', 'description' => 'The envelope cancelled.'],
                'status' => ['title' => 'Status', 'description' => 'voided.'],
                'voided' => ['title' => 'Voided', 'description' => 'True when it was cancelled.'],
            ],
        ];
    }
}
