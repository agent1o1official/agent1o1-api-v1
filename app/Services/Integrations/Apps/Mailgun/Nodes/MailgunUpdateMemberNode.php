<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'mailgun_update_member', category: 'mailgun')]
class MailgunUpdateMemberNode extends AbstractMailgunNode
{
    public function name(): string
    {
        return 'Mailgun: Update List Member';
    }

    public function description(): string
    {
        return 'Changes a list member\'s name, data or subscription. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list' => $this->listField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'name' => Field::text('Name'),
                'vars' => Field::advanced(Field::json('Custom data (JSON)')),
                'subscribed' => Field::advanced(Field::select('Subscription', ['unchanged' => 'Leave as it is', 'yes' => 'Subscribed', 'no' => 'Unsubscribed'], null, 'unchanged')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $vars = $this->decoded($config['vars'] ?? null, 'The custom data');
        $subscribed = Cast::string($config['subscribed'] ?? 'unchanged');
        $form = [
            'name' => filled($config['name'] ?? null) ? $this->oneLine($config['name']) : null,
            'vars' => $vars === null ? null : json_encode($vars),
            'subscribed' => in_array($subscribed, ['yes', 'no'], true) ? $subscribed : null,
        ];

        if (array_filter($form, fn (mixed $value): bool => $value !== null) === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        $updated = (array) $this->mailgun($context, $config, 'PUT', '/v3/lists/'.$this->listAddress($config).'/members/'.rawurlencode($this->email($config)), $form);

        return $this->shapeMember(Cast::array($updated['member'] ?? ['address' => $this->email($config)]));
    }
}
