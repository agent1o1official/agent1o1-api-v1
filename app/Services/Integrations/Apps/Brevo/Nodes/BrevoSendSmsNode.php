<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'brevo_send_sms', category: 'brevo')]
class BrevoSendSmsNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Send Transactional SMS';
    }

    public function description(): string
    {
        return 'Sends one text message through Brevo (needs SMS credits).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['sender', 'recipient', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'sender' => Field::text('From', 'Up to 11 letters, or up to 15 digits.', 'Acme'),
                'recipient' => Field::text('To', 'International format without the +, or with it.', '+14155550199'),
                'content' => Field::textarea('Message'),
                'type' => Field::select('Kind', ['transactional' => 'Transactional (receipts, codes)', 'marketing' => 'Marketing'], 'Marketing messages carry an unsubscribe line and need consent.', 'transactional'),
                'tag' => Field::advanced(Field::text('Tag')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sender = $this->requiredString($config, 'sender', 'The sender');
        $recipient = Cast::string(preg_replace('/[\s().-]+/', '', ltrim(trim(Cast::string($config['recipient'] ?? '')), '+')));
        $type = Cast::string($config['type'] ?? 'transactional');

        if (preg_match('/^(?:[A-Za-z0-9 ]{1,11}|\d{1,15})$/', $sender) !== 1) {
            throw new InvalidArgumentException('The sender is up to 11 letters and digits, or up to 15 digits.');
        }

        if (preg_match('/^[1-9]\d{6,14}$/', $recipient) !== 1) {
            throw new InvalidArgumentException('The recipient must be an international phone number, e.g. +14155550199.');
        }

        $result = (array) $this->brevo($context, $config, 'POST', '/transactionalSMS/sms', [
            'sender' => $sender,
            'recipient' => $recipient,
            'content' => $this->requiredString($config, 'content', 'The message'),
            'type' => in_array($type, ['transactional', 'marketing'], true) ? $type : 'transactional',
            'tag' => filled($config['tag'] ?? null) ? Cast::string($config['tag']) : null,
        ]);

        return ['sent' => true, 'message_id' => $result['messageId'] ?? null, 'credits_used' => $result['usedCredits'] ?? null, 'credits_left' => $result['remainingCredits'] ?? null, 'recipient' => $recipient];
    }
}
