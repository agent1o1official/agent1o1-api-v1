<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Email\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Str;

/**
 * Checks an address without sending to it: its shape, and that its domain
 * can receive mail (an MX or address record). Needs no connected account.
 */
#[AsNode(type: 'email_validate_address', category: 'smtp')]
class EmailValidateAddressNode implements DeclaresEffect, Node
{
    /**
     * Domains people use for throwaway addresses.
     *
     * @var list<string>
     */
    private const array DISPOSABLE = ['mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'trashmail.com', 'yopmail.com', 'sharklasers.com', 'getnada.com', 'throwawaymail.com'];

    /**
     * Mailbox providers that give anyone a free address.
     *
     * @var list<string>
     */
    private const array FREE = ['gmail.com', 'googlemail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'live.com', 'icloud.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'mail.com', 'zoho.com'];

    public function name(): string
    {
        return 'Email: Validate Address';
    }

    public function description(): string
    {
        return 'Checks that an email address is well formed and that its domain accepts mail, and flags free and throwaway providers. Nothing is sent and no account is needed.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                'email' => Field::text('Email address', null, 'name@example.com'),
                'check_domain' => Field::boolean('Check the domain accepts mail', 'Looks up the domain\'s mail records (a DNS lookup).', true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $email = strtolower(trim(Cast::string($config['email'] ?? '')));
        $wellFormed = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
        $domain = $wellFormed ? Str::afterLast($email, '@') : null;
        $checkDomain = filter_var($config['check_domain'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $acceptsMail = null;

        if ($wellFormed && $checkDomain) {
            $acceptsMail = checkdnsrr($domain.'.', 'MX') || checkdnsrr($domain.'.', 'A') || checkdnsrr($domain.'.', 'AAAA');
        }

        return [
            'email' => $email,
            'valid' => $wellFormed && $acceptsMail !== false,
            'well_formed' => $wellFormed,
            'domain' => $domain,
            'domain_accepts_mail' => $acceptsMail,
            'local_part' => $wellFormed ? substr($email, 0, Cast::int(strrpos($email, '@'))) : null,
            'is_free_provider' => $domain !== null && in_array($domain, self::FREE, true),
            'is_disposable' => $domain !== null && in_array($domain, self::DISPOSABLE, true),
        ];
    }
}
