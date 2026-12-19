<?php

declare(strict_types=1);

namespace App\Services\Admin\Audit;

use App\Models\Admin\SuperAdminAuditLog;

/**
 * How an audit entry is hashed and linked to the one before it: an HMAC, keyed from APP_KEY, over the entry and the previous hash.
 *
 * Someone who can only write to the database can change a row but can't redo
 * the chain after it, so the change shows. The content is encoded canonically
 * (sorted keys, fixed field order, a JSON round trip) so the hash written
 * matches the one recomputed from what the database hands back.
 */
final readonly class AuditChain
{
    private const array FIELDS = ['sequence', 'previous_hash', 'super_admin_id', 'actor_label', 'action', 'subject_type', 'subject_id', 'before', 'after', 'reason', 'ip_address', 'user_agent', 'request_id'];

    /** Hash an entry. */
    public static function hash(SuperAdminAuditLog $entry): string
    {
        $content = [];

        foreach (self::FIELDS as $field) {
            $content[] = $entry->getAttribute($field);
        }

        $content[] = $entry->created_at?->format('Y-m-d H:i:s');

        return hash_hmac('sha256', self::encode($content), 'super-admin-audit-chain|'.config()->string('app.key'));
    }

    /** Encode a value canonically. */
    private static function encode(mixed $value): string
    {
        return json_encode(self::canonical(json_decode(json_encode($value, JSON_THROW_ON_ERROR), true)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Sort object keys at every depth, leaving lists in order. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(self::canonical(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
