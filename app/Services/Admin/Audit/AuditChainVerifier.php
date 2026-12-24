<?php

declare(strict_types=1);

namespace App\Services\Admin\Audit;

use App\Models\Admin\SuperAdminAuditLog;

/**
 * Walk the audit log in order and check its chain: none missing, none changed, none slipped in.
 *
 * It can't see entries cut off the end, since nothing after them points back:
 * keep the head hash it reports somewhere the database's writers can't reach,
 * and pass it as the expected head later.
 */
final readonly class AuditChainVerifier
{
    /**
     * Verify it.
     *
     * @return array{intact: bool, checked: int, head_sequence: ?int, head_hash: ?string, break: ?array{sequence: ?int, id: string, reason: string, message: string}}
     */
    public function verify(?string $expectedHead = null): array
    {
        $expectedSequence = 1;
        $previousHash = null;
        $checked = 0;
        $break = null;

        foreach (SuperAdminAuditLog::query()->orderByRaw('sequence is null desc')->orderBy('sequence')->oldest()->cursor() as $entry) {
            $problem = $this->problem($entry, $expectedSequence, $previousHash);

            if ($problem !== null) {
                $break = ['sequence' => $entry->sequence, 'id' => $entry->id, ...$problem];

                break;
            }

            $checked++;
            $expectedSequence++;
            $previousHash = $entry->hash;
        }

        if ($break === null && $expectedHead !== null && ! hash_equals($expectedHead, (string) $previousHash)) {
            $break = ['sequence' => $expectedSequence - 1, 'id' => '', 'reason' => 'head_mismatch', 'message' => 'The newest entry is not the one you recorded: entries may have been removed from the end of the log.'];
        }

        return ['intact' => $break === null, 'checked' => $checked, 'head_sequence' => $checked > 0 ? $expectedSequence - 1 : null, 'head_hash' => $previousHash, 'break' => $break];
    }

    /**
     * Find what is wrong with one entry, if anything.
     *
     * @return ?array{reason: string, message: string}
     */
    private function problem(SuperAdminAuditLog $entry, int $expectedSequence, ?string $previousHash): ?array
    {
        return match (true) {
            $entry->sequence === null => ['reason' => 'unchained_entry', 'message' => 'An entry was written without being chained to the log.'],
            $entry->sequence !== $expectedSequence => ['reason' => 'sequence_gap', 'message' => "Entry {$expectedSequence} is missing: the log jumps to {$entry->sequence}."],
            $entry->previous_hash !== $previousHash => ['reason' => 'previous_hash_mismatch', 'message' => "Entry {$entry->sequence} is not chained to the entry before it."],
            ! hash_equals(AuditChain::hash($entry), (string) $entry->hash) => ['reason' => 'hash_mismatch', 'message' => "Entry {$entry->sequence} was changed after it was written."],
            default => null,
        };
    }
}
