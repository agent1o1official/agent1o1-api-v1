<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'mailgun_add_suppression', category: 'mailgun')]
class MailgunAddSuppressionNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Suppress Address';
    }

    public function description(): string
    {
        return 'Stops Mailgun sending to an address: as a bounce, an unsubscribe or a spam complaint.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email', 'kind'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'kind' => Field::select('As', ['bounces' => 'Bounce', 'unsubscribes' => 'Unsubscribe', 'complaints' => 'Spam complaint'], null, 'unsubscribes'),
                'reason' => Field::advanced(Field::text('Reason', 'For a bounce: why. For an unsubscribe: the tag it applies to (empty is all).')),
                'domain' => Field::advanced(Field::text('Domain', 'Another domain of the account. Empty uses the connection\'s.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $domain = $this->domain($context, $config);
        $kind = Cast::string($config['kind'] ?? 'unsubscribes');
        $email = $this->email($config);
        $reason = $this->oneLine($config['reason'] ?? '');

        $form = match ($kind) {
            'bounces' => ['address' => $email, 'error' => $reason === '' ? null : $reason],
            'unsubscribes' => ['address' => $email, 'tag' => $reason === '' ? '*' : $reason],
            'complaints' => ['address' => $email],
            default => throw new InvalidArgumentException("\"{$kind}\" is not a suppression list."),
        };

        $this->mailgun($context, $config, 'POST', "/v3/{$domain}/{$kind}", $form);

        return ['suppressed' => true, 'email' => $email, 'kind' => $kind];
    }
}
