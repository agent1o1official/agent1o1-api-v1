<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use Illuminate\Support\Str;

/**
 * Makes a fetch error safe to keep: the source's own key is cut out, and so
 * is anything else shaped like a credential (a bearer token, a `key=` query
 * value, a provider key prefix), before it is trimmed to fit the column.
 */
final class DiscoveryErrors
{
    /**
     * @var list<string>
     */
    private const array PATTERNS = [
        '/(Bearer\s+)[A-Za-z0-9._~+\/=-]+/i',
        '/((?:api[_-]?)?key=)[^&\s"\']+/i',
        '/(x-(?:goog-)?api-key["\']?\s*[:=]\s*["\']?)[^"\'\s,}]+/i',
        '/()\b(?:sk-(?:ant-|or-|proj-)?|gsk_|xai-|AIza|fw_)[A-Za-z0-9_-]{8,}/',
    ];

    /**
     * @param  list<string>  $secrets
     */
    public static function scrub(string $message, array $secrets = [], int $limit = 1000): string
    {
        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        foreach (self::PATTERNS as $pattern) {
            $message = (string) preg_replace($pattern, '$1[redacted]', $message);
        }

        return Str::limit(trim($message), $limit - 3);
    }
}
