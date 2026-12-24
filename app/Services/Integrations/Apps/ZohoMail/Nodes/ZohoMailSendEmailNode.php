<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'zoho_mail_send_email', category: 'zoho_mail')]
class ZohoMailSendEmailNode extends AbstractZohoMailNode
{
    public function name(): string
    {
        return 'Zoho Mail: Send Email';
    }

    public function description(): string
    {
        return 'Sends an email from the connected account.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['to', 'subject', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'to' => Field::emails('To'),
                'subject' => Field::text('Subject'),
                'content' => Field::textarea('Message'),
                'html' => Field::advanced(Field::boolean('The message is HTML', null, false)),
                'cc' => Field::advanced(Field::emails('Cc')),
                'bcc' => Field::advanced(Field::emails('Bcc')),
                'from' => Field::advanced(Field::text('From', 'An address of the account. Empty uses the main address.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $to = $this->addresses($config, 'to', true);
        $from = filled($config['from'] ?? null) ? $this->addresses($config, 'from', true)[0] : null;

        if ($from === null) {
            $id = $this->accountId($context, $config);
            $mine = collect((array) ($this->mail($context, $config, 'GET', 'accounts')['data'] ?? []))->first(fn (mixed $account): bool => is_array($account) && Cast::string($account['accountId'] ?? '') === $id);
            $from = data_get($mine, 'primaryEmailAddress') ?? data_get($mine, 'mailboxAddress') ?? throw new RuntimeException('Zoho Mail did not show the address to send from. Fill in From.');
        }

        $sent = $this->account($context, $config, 'POST', '/messages', [], array_filter([
            'fromAddress' => $from,
            'toAddress' => implode(',', $to),
            'ccAddress' => $this->addresses($config, 'cc') ? implode(',', $this->addresses($config, 'cc')) : null,
            'bccAddress' => $this->addresses($config, 'bcc') ? implode(',', $this->addresses($config, 'bcc')) : null,
            'subject' => $this->requiredString($config, 'subject', 'The subject'),
            'content' => $this->requiredString($config, 'content', 'The message'),
            'mailFormat' => ($config['html'] ?? false) ? 'html' : 'plaintext',
        ], fn (mixed $value): bool => $value !== null));

        return ['sent' => true, 'from' => $from, 'to' => $to, 'id' => data_get($sent, 'data.messageId') !== null ? Cast::string(data_get($sent, 'data.messageId')) : null];
    }
}
