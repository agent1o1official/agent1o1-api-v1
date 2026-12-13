<?php

declare(strict_types=1);

namespace App\Services\Admin\Audit;

use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Record every change a super admin makes, from the API or the command line, as the next link of the audit chain.
 *
 * The subject is kept as a snake_case label of its class plus its key, so new
 * models never need registering. Recording also marks the request as audited,
 * so the fallback audit middleware adds nothing.
 */
final readonly class AdminAudit
{
    public const string AUDITED_ATTRIBUTE = 'super_admin_audited';

    public const string REQUEST_ID_ATTRIBUTE = 'super_admin_request_id';

    /** The key of the PostgreSQL advisory lock that orders appends. */
    private const int ADVISORY_LOCK = 724901347;

    /**
     * Record a change.
     *
     * @param  ?array<string, mixed>  $before
     * @param  ?array<string, mixed>  $after
     */
    public function record(?SuperAdmin $actor, string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?string $reason = null, ?string $actorLabel = null): SuperAdminAuditLog
    {
        $request = request();
        $overHttp = $request->route() !== null;
        $request->attributes->set(self::AUDITED_ATTRIBUTE, true);
        $key = $subject?->getKey();

        return $this->append([
            'super_admin_id' => $actor?->id,
            'actor_label' => $actorLabel ?? $this->defaultActorLabel($actor),
            'action' => $action,
            'subject_type' => $subject instanceof Model ? Str::snake(class_basename($subject)) : null,
            'subject_id' => is_scalar($key) ? (string) $key : null,
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'ip_address' => $overHttp ? $request->ip() : null,
            'user_agent' => $overHttp ? Str::limit((string) $request->userAgent(), 500, '') : null,
            'request_id' => $overHttp ? $this->requestId($request) : null,
        ]);
    }

    /**
     * Record an update as a diff of what changed; nothing is written when nothing changed.
     *
     * @param  array<string, mixed>  $original
     */
    public function recordChanges(?SuperAdmin $actor, string $action, Model $subject, array $original, ?string $reason = null, ?string $actorLabel = null): ?SuperAdminAuditLog
    {
        $changes = array_diff_key($subject->getChanges(), ['updated_at' => true]);

        if ($changes === []) {
            return null;
        }

        return $this->record($actor, $action, $subject, array_intersect_key($original, $changes) + array_fill_keys(array_keys($changes), null), $changes, $reason, $actorLabel);
    }

    /**
     * Write the entry as the next link, reading the chain's end under a lock that lasts until the transaction commits.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function append(array $attributes): SuperAdminAuditLog
    {
        return DB::transaction(function () use ($attributes): SuperAdminAuditLog {
            $newest = SuperAdminAuditLog::query()->whereNotNull('sequence')->orderByDesc('sequence');

            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(?)', [self::ADVISORY_LOCK]);
                $last = $newest->first(['sequence', 'hash']);
            } else {
                $last = $newest->lockForUpdate()->first(['sequence', 'hash']);
            }

            $entry = new SuperAdminAuditLog($attributes);
            $entry->forceFill(['sequence' => ($last->sequence ?? 0) + 1, 'previous_hash' => $last?->hash, 'created_at' => now()->startOfSecond()]);
            $entry->hash = AuditChain::hash($entry);
            $entry->save();

            return $entry;
        });
    }

    /** Get who to name when no actor label was given: nobody besides the super admin, else the command line or the system. */
    private function defaultActorLabel(?SuperAdmin $actor): ?string
    {
        if ($actor instanceof SuperAdmin) {
            return null;
        }

        return app()->runningInConsole() ? 'cli:'.get_current_user() : 'system';
    }

    /** Get the id the request goes by, for the log. */
    private function requestId(Request $request): ?string
    {
        $id = $request->headers->get('X-Request-Id') ?? $request->attributes->get(self::REQUEST_ID_ATTRIBUTE);

        return is_string($id) && $id !== '' ? Str::limit($id, 64, '') : null;
    }
}
