<?php

declare(strict_types=1);

namespace App\Services\Billing\Abuse;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;

/**
 * Fingerprints that tie a new account to earlier ones, kept only as keyed hashes.
 *
 * Emails are compared without +tags, and Gmail addresses without dots.
 */
final class IdentitySignals
{
    /** Get a hash of the normalised email. */
    public function emailHash(User $user): string
    {
        [$local, $domain] = array_pad(explode('@', mb_strtolower(trim($user->email)), 2), 2, '');
        $local = explode('+', $local, 2)[0];

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $this->hash("email:{$local}@{$domain}");
    }

    /** Get a hash of the first Google or GitHub account the user signed in with. */
    public function oauthHash(User $user): ?string
    {
        $account = $user->socialAccounts()->oldest()->first();

        return $account === null ? null : $this->hash("oauth:{$account->provider}:{$account->provider_id}");
    }

    /** Get a hash of the network the user signed up from: a /24 for IPv4, a /64 for IPv6. */
    public function networkHash(User $user): ?string
    {
        $ip = $user->authEvents()->where('event', AuthEvent::Registered)->oldest()->value('ip_address');

        if (! is_string($ip) || $ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $this->hash('net:'.implode('.', array_slice(explode('.', $ip), 0, 3)).'.0/24');
        }

        $packed = inet_pton($ip);

        return $packed === false || strlen($packed) !== 16 ? null : $this->hash('net:'.bin2hex(substr($packed, 0, 8)).'::/64');
    }

    /** Determine whether the user's email is at a throwaway domain. */
    public function isDisposableEmail(User $user): bool
    {
        $domain = mb_strtolower(substr(strrchr($user->email, '@') ?: '', 1));

        return in_array($domain, config()->array('billing.abuse.disposable_domains'), true);
    }

    /** Hash a value with the app key, so the hashes are useless outside this app. */
    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, config()->string('app.key'));
    }
}
