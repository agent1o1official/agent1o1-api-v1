<?php

declare(strict_types=1);

namespace App\Console\Commands\Runtime;

use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Loop\TurnRunner;
use App\Services\Runtime\Safety\ActionResumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Fail turns whose worker died, so their sessions take messages again, and start waiting ones that were missed. */
#[Signature('runtime:fail-stale-turns')]
#[Description('Fail runtime turns that stopped without finishing')]
final class FailStaleTurnsCommand extends Command
{
    /** Execute the console command. */
    public function handle(TurnRunner $runner, TurnLoop $loop, ActionResumer $resumer): int
    {
        $stale = Turn::query()
            ->whereIn('status', TurnStatus::inFlight())
            ->where('updated_at', '<', now()->subMinutes(config()->integer('runtime.turn_stale_after_minutes')))
            ->get();

        foreach ($stale as $turn) {
            $runner->failLost($turn);
        }

        // Everything on these was decided long ago, yet they never resumed.
        $cutoff = now()->subMinutes(config()->integer('runtime.turn_stale_after_minutes'));
        $interrupted = Turn::query()
            ->where('status', TurnStatus::AwaitingApproval)
            ->where('updated_at', '<', $cutoff)
            ->whereDoesntHave('toolCalls', fn (Builder $calls): Builder => $calls->where('status', ToolCallStatus::AwaitingApproval)->orWhere('updated_at', '>=', $cutoff))
            ->get()
            ->filter(fn (Turn $turn): bool => $resumer->closeInterrupted($turn))
            ->count();

        $started = $loop->startMissed();
        $this->components->info("{$stale->count()} stale turns failed, {$interrupted} interrupted turns closed, {$started} waiting turns started.");

        return self::SUCCESS;
    }
}
