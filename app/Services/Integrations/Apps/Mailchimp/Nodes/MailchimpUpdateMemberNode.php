<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'mailchimp_update_member', category: 'mailchimp')]
class MailchimpUpdateMemberNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Update Member';
    }

    public function description(): string
    {
        return 'Changes details of a person already on an audience (name, merge fields, VIP, language). Fails if they are not on it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'new_email' => Field::advanced(Field::text('New email address', 'Change their address.')),

                'first_name' => Field::text('First name'),
                'last_name' => Field::text('Last name'),
                'phone' => Field::advanced(Field::text('Phone')),
                'merge_fields' => Field::advanced(Field::json('Other merge fields (JSON)', 'Your own audience fields by tag, e.g. {"COMPANY": "Acme", "BIRTHDAY": "03/15"}.')),

                'vip' => Field::advanced(Field::select('VIP', ['unchanged' => 'Leave as it is', 'yes' => 'Yes', 'no' => 'No'], null, 'unchanged')),
                'language' => Field::advanced(Field::text('Language', null, 'en')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $vip = Cast::string($config['vip'] ?? 'unchanged');
        $merge = $this->mergeFields($config);

        $body = [
            'email_address' => filled($config['new_email'] ?? null) ? $this->email($config, 'new_email') : null,
            'merge_fields' => $merge === [] ? null : $merge,
            'vip' => $vip === 'yes' ? true : ($vip === 'no' ? false : null),
            'language' => filled($config['language'] ?? null) ? Cast::string($config['language']) : null,
        ];

        if (array_filter($body, fn (mixed $value): bool => $value !== null) === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeMember(Cast::array($this->mailchimp($context, $config, 'PATCH', $this->memberPath($config), $body)));
    }
}
