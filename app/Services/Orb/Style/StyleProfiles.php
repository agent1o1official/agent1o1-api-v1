<?php

declare(strict_types=1);

namespace App\Services\Orb\Style;

use App\Enums\Orb\StyleKind;
use App\Enums\Orb\StyleSource;
use App\Models\Orb\StyleRevision;
use Illuminate\Support\Facades\Cache;

/**
 * How a member likes Orb's words and finished work: short notes they write, or that Orb learns from their feedback once they agreed to that.
 *
 * Every change is a new version, so any can be brought back; empty notes
 * clear a style.
 */
final readonly class StyleProfiles
{
    public const int MAX_CHARS = 4000;

    /** Get the member's current version of a kind. */
    public function current(string $workspaceId, string $userId, StyleKind $kind): ?StyleRevision
    {
        return StyleRevision::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->where('kind', $kind)->orderByDesc('version')->first();
    }

    /** Get the member's current notes, or null when there are none. */
    public function notes(string $workspaceId, string $userId, StyleKind $kind): ?string
    {
        $notes = trim($this->current($workspaceId, $userId, $kind)->notes ?? '');

        return $notes === '' ? null : $notes;
    }

    /** Save new notes as the next version. */
    public function update(string $workspaceId, string $userId, StyleKind $kind, string $notes, StyleSource $source, ?string $reason = null): StyleRevision
    {
        /** @var StyleRevision */
        return Cache::lock("orb-style:{$workspaceId}:{$userId}:{$kind->value}", 10)->block(5, fn (): StyleRevision => StyleRevision::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'kind' => $kind,
            'version' => ($this->current($workspaceId, $userId, $kind)->version ?? 0) + 1,
            'notes' => mb_substr(trim($notes), 0, self::MAX_CHARS),
            'source' => $source,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
        ]));
    }

    /** Describe the member's styles for Orb's instructions, or nothing when there are none. */
    public function describe(string $workspaceId, ?string $userId): string
    {
        if ($userId === null) {
            return '';
        }

        $text = '';

        foreach (StyleKind::cases() as $kind) {
            $notes = $this->notes($workspaceId, $userId, $kind);
            $text .= $notes === null ? '' : "\n{$kind->heading()}:\n{$notes}";
        }

        return $text;
    }
}
