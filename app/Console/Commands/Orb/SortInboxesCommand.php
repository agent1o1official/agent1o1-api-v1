<?php

declare(strict_types=1);

namespace App\Console\Commands\Orb;

use App\Enums\Workspaces\Permission;
use App\Jobs\Orb\SortInboxJob;
use App\Models\Orb\Inbox;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Queue a check of every mailbox Orb sorts, switching off those of members who can't use Orb any more; run every five minutes. */
#[Signature('orb:sort-inboxes')]
#[Description('Sort new mail for members who asked Orb to')]
final class SortInboxesCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        foreach (Inbox::query()->with(['workspace', 'user'])->where('enabled', true)->lazyById(100) as $inbox) {
            if (! ($inbox->workspace->roleOf($inbox->user)?->has(Permission::AssistantUse) ?? false) || $inbox->workspace->isSuspended()) {
                $inbox->update(['enabled' => false, 'last_error' => 'You can no longer use Orb in this workspace.']);

                continue;
            }

            dispatch(new SortInboxJob($inbox->id));
        }

        return self::SUCCESS;
    }
}
