<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Models\Admin\SuperAdmin;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\Audit\AdminAudit;
use Carbon\CarbonInterface;

/** Publish, schedule and withdraw changelog entries; saving never shows anything to readers. */
final readonly class Changelog
{
    public function __construct(private AdminAudit $audit) {}

    /** Publish now, or at a later time. */
    public function publish(SuperAdmin $actor, ChangelogEntry $entry, ?CarbonInterface $at): ChangelogEntry
    {
        $entry->update($at instanceof CarbonInterface && $at->isFuture() ? ['status' => 'scheduled', 'scheduled_for' => $at] : ['status' => 'published', 'published_at' => now(), 'scheduled_for' => null]);
        $this->audit->record($actor, 'changelog.published', $entry, null, ['status' => $entry->getAttribute('status'), 'scheduled_for' => $at?->toIso8601String()]);

        return $entry;
    }

    /** Take an entry back to a draft. */
    public function unpublish(SuperAdmin $actor, ChangelogEntry $entry): ChangelogEntry
    {
        $entry->update(['status' => 'draft', 'scheduled_for' => null]);
        $this->audit->record($actor, 'changelog.unpublished', $entry);

        return $entry;
    }

    /** Publish the scheduled entries that are due, getting how many. */
    public function publishDue(): int
    {
        return ChangelogEntry::query()->where('status', 'scheduled')->where('scheduled_for', '<=', now())->update(['status' => 'published', 'published_at' => now()]);
    }
}
