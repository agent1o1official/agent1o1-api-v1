<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

/**
 * Keep a reader's place across batches: where the whole read began, and the page token to carry on from.
 *
 * A source's cursor is the plain time of its last complete read, or, part way through one, a record of that time,
 * the page to carry on from and when the read began, so the time only moves once every page has been read.
 */
trait ReadsInPages
{
    /**
     * Read the cursor into the time to read since, the page to carry on from and when this read began.
     *
     * @return array{since: ?string, page: ?string, began: string}
     */
    protected function place(?string $cursor, string $now): array
    {
        $decoded = $cursor !== null && str_starts_with($cursor, '{') ? json_decode($cursor, true) : null;

        if (is_array($decoded)) {
            return [
                'since' => is_string($decoded['since'] ?? null) ? $decoded['since'] : null,
                'page' => is_string($decoded['page'] ?? null) ? $decoded['page'] : null,
                'began' => is_string($decoded['began'] ?? null) ? $decoded['began'] : $now,
            ];
        }

        return ['since' => $cursor, 'page' => null, 'began' => $now];
    }

    /**
     * Get the cursor to save: the time this read began once there are no more pages, else the place to carry on from.
     *
     * @param  array{since: ?string, page: ?string, began: string}  $place
     */
    protected function cursorAfter(array $place, ?string $nextPage): string
    {
        return $nextPage === null ? $place['began'] : json_encode(['since' => $place['since'], 'page' => $nextPage, 'began' => $place['began']], JSON_THROW_ON_ERROR);
    }
}
