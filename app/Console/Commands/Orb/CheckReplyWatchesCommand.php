<?php

declare(strict_types=1);

namespace App\Console\Commands\Orb;

use App\Enums\Orb\ReplyWatchStatus;
use App\Jobs\Orb\CheckReplyWatchJob;
use App\Models\Orb\ReplyWatch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Check the watched email threads whose reminder date has come. */
#[Signature('orb:check-reply-watches')]
#[Description('Check watched email threads whose reminder is due')]
final class CheckReplyWatchesCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        foreach (ReplyWatch::query()->where('status', ReplyWatchStatus::Waiting)->where('remind_at', '<=', now())->lazyById(100) as $watch) {
            dispatch(new CheckReplyWatchJob($watch->id));
        }

        return self::SUCCESS;
    }
}
