<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\Audit\AdminAudit;
use Carbon\CarbonInterface;

/** Publish, schedule and withdraw changelog entries; saving never shows anything to readers. */
final readonly class Changelog
{
    public function __construct(private AdminAudit $audit) {}

    /**
     * Publish now, or at a later time; an entry that is already live keeps its date.
     *
     * @throws AdminRefused
     */
    public function publish(SuperAdmin $actor, ChangelogEntry $entry, ?CarbonInterface $at): ChangelogEntry
    {
        if ($entry->getAttribute('status') === 'published') {
            if ($at instanceof CarbonInterface && $at->isFuture()) {
                throw new AdminRefused('This entry is already published. Unpublish it before scheduling it.', 409);
            }

            return $entry;
        }

        $before = ['status' => $entry->getAttribute('status')];
        $entry->update($at instanceof CarbonInterface && $at->isFuture() ? ['status' => 'scheduled', 'scheduled_for' => $at] : ['status' => 'published', 'published_at' => now(), 'scheduled_for' => null]);
        $this->audit->record($actor, 'changelog.published', $entry, $before, ['status' => $entry->getAttribute('status'), 'scheduled_for' => $at?->toIso8601String()]);

        return $entry;
    }

    /** Take an entry back to a draft. */
    public function unpublish(SuperAdmin $actor, ChangelogEntry $entry): ChangelogEntry
    {
        $before = ['status' => $entry->getAttribute('status')];
        $entry->update(['status' => 'draft', 'scheduled_for' => null]);
        $this->audit->record($actor, 'changelog.unpublished', $entry, $before, ['status' => 'draft']);

        return $entry;
    }

    /** Publish the scheduled entries that are due, dated when they were meant to go out, getting how many. */
    public function publishDue(): int
    {
        $due = ChangelogEntry::query()->where('status', 'scheduled')->where('scheduled_for', '<=', now())->get();

        foreach ($due as $entry) {
            $entry->update(['status' => 'published', 'published_at' => $entry->scheduled_for, 'scheduled_for' => null]);
            $this->audit->record(null, 'changelog.published', $entry, ['status' => 'scheduled'], ['status' => 'published'], actorLabel: 'scheduler');
        }

        return $due->count();
    }
}
