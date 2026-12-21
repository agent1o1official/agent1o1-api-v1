<?php

declare(strict_types=1);

namespace App\Console\Commands\Orb;

use App\Actions\Orb\DeleteThreads;
use App\Enums\Orb\ThreadKind;
use App\Models\Orb\Thread;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Delete private chats with Orb once their time is up, with everything said in them. */
#[Signature('orb:forget-private-chats')]
#[Description('Delete private chats with Orb whose time is up')]
final class ForgetPrivateChatsCommand extends Command
{
    /** Execute the console command. */
    public function handle(DeleteThreads $delete): int
    {
        $forgotten = 0;

        foreach (Thread::query()->where('kind', ThreadKind::Private)->where('expires_at', '<=', now())->lazyById(100) as $thread) {
            $forgotten += $delete->handle(Thread::query()->whereKey($thread->id));
        }

        $this->components->info("Forgot {$forgotten} private chats.");

        return self::SUCCESS;
    }
}
