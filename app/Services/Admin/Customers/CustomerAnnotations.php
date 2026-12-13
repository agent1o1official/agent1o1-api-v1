<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAccountNote;
use App\Models\Admin\SuperAdminAccountTag;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Notes and tags super admins keep on a customer; each change is audited, with a note's id but never its text. */
final readonly class CustomerAnnotations
{
    public const int MAX_TAGS = 8;

    public function __construct(private AdminAudit $audit) {}

    /**
     * Get a record's notes, newest first.
     *
     * @return Collection<int, SuperAdminAccountNote>
     */
    public function notes(User|Workspace $subject): Collection
    {
        return SuperAdminAccountNote::query()->with('author')
            ->where('subject_type', CustomerSubjects::label($subject))->where('subject_id', $subject->id)->latest()->orderByDesc('id')->get();
    }

    /**
     * Get a record's tags.
     *
     * @return list<string>
     */
    public function tags(User|Workspace $subject): array
    {
        return $this->tagsFor(CustomerSubjects::label($subject), [$subject->id])[$subject->id] ?? [];
    }

    /**
     * Get the tags of many records of one kind in one query.
     *
     * @param  array<int, int|string>  $ids
     *
     * @return array<string, list<string>>
     */
    public function tagsFor(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $tags = [];

        foreach (SuperAdminAccountTag::query()->where('subject_type', $type)->whereIn('subject_id', $ids)->orderBy('tag')->get(['subject_id', 'tag']) as $row) {
            $tags[Cast::string($row->getAttribute('subject_id'))][] = Cast::string($row->getAttribute('tag'));
        }

        return $tags;
    }

    /** Add a note. */
    public function addNote(SuperAdmin $actor, User|Workspace $subject, string $body): SuperAdminAccountNote
    {
        $note = SuperAdminAccountNote::query()->create(['subject_type' => CustomerSubjects::label($subject), 'subject_id' => $subject->id, 'super_admin_id' => $actor->id, 'body' => trim($body)]);
        $this->audit->record($actor, 'customers.note_added', $subject, after: ['note_id' => $note->id]);

        return $note->load('author');
    }

    /** Delete a note. */
    public function deleteNote(SuperAdmin $actor, User|Workspace $subject, SuperAdminAccountNote $note): void
    {
        $note->delete();
        $this->audit->record($actor, 'customers.note_deleted', $subject, before: ['note_id' => $note->id, 'author_id' => $note->getAttribute('super_admin_id')]);
    }

    /**
     * Make a record's tags exactly these, keeping who added the ones that stay.
     *
     * @param  list<string>  $tags
     *
     * @return list<string>
     */
    public function syncTags(SuperAdmin $actor, User|Workspace $subject, array $tags): array
    {
        $tags = self::normalise($tags);
        $type = CustomerSubjects::label($subject);
        $before = $this->tags($subject);

        DB::transaction(function () use ($actor, $subject, $type, $tags, $before): void {
            SuperAdminAccountTag::query()->where('subject_type', $type)->where('subject_id', $subject->id)->whereNotIn('tag', $tags)->delete();

            foreach (array_diff($tags, $before) as $tag) {
                SuperAdminAccountTag::query()->create(['subject_type' => $type, 'subject_id' => $subject->id, 'tag' => $tag, 'super_admin_id' => $actor->id]);
            }
        });

        $after = $this->tags($subject);

        if ($before !== $after) {
            $this->audit->record($actor, 'customers.tags_changed', $subject, ['tags' => $before], ['tags' => $after]);
        }

        return $after;
    }

    /**
     * Lower-case, trim, de-duplicate and sort tags.
     *
     * @param  list<string>  $tags
     *
     * @return list<string>
     */
    public static function normalise(array $tags): array
    {
        $tags = array_values(array_unique(array_filter(array_map(fn (string $tag): string => mb_strtolower(trim($tag)), $tags), fn (string $tag): bool => $tag !== '')));
        sort($tags);

        return $tags;
    }
}
