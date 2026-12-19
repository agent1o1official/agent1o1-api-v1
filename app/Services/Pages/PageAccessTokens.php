<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Models\Pages\Page;
use Illuminate\Support\Facades\Hash;

/**
 * What a visitor holds after entering a page's password: a short-lived token sent back as X-Page-Access.
 *
 * It signs the page, its link, the expiry and the stored password hash, so a
 * new password or link signs everyone out with no session state kept.
 */
final readonly class PageAccessTokens
{
    public const string HEADER = 'X-Page-Access';

    private const int TTL_SECONDS = 12 * 3600;

    /** Get a token for the right password, or null. */
    public function attempt(Page $page, string $password): ?string
    {
        if ($page->password === null || ! Hash::check($password, $page->password)) {
            return null;
        }

        $expires = now()->addSeconds(self::TTL_SECONDS)->getTimestamp();

        return $expires.'.'.$this->signature($page, $expires);
    }

    /** Determine whether a token still opens the page. */
    public function allows(Page $page, ?string $token): bool
    {
        if ($page->password === null || $token === null || ! str_contains($token, '.')) {
            return false;
        }

        [$expires, $signature] = explode('.', $token, 2);

        return ctype_digit($expires) && (int) $expires > now()->getTimestamp() && hash_equals($this->signature($page, (int) $expires), $signature);
    }

    /** Sign a token's parts. */
    private function signature(Page $page, int $expires): string
    {
        return hash_hmac('sha256', "{$page->id}|{$page->public_token}|{$expires}|{$page->password}", config()->string('app.key'));
    }
}
