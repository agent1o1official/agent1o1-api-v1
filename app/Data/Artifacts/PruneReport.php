<?php

declare(strict_types=1);

namespace App\Data\Artifacts;

/** What a prune removed, or in a dry run would remove. */
final readonly class PruneReport
{
    /**
     * @param  int  $orphaned  customer files of disconnected channels, deleted now and removed for good after the retention period
     * @param  int  $stillNamed  customer files of disconnected channels kept because a message still names them
     * @param  int  $purged  versions deleted long enough ago, rows and bytes
     * @param  int  $withoutWorkspace  stored files of workspaces that no longer exist
     * @param  int  $inbox  files left behind by channel messages that were never read
     */
    public function __construct(
        public int $orphaned = 0,
        public int $stillNamed = 0,
        public int $purged = 0,
        public int $withoutWorkspace = 0,
        public int $inbox = 0,
    ) {}
}
