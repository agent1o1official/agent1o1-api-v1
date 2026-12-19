<?php

declare(strict_types=1);

namespace App\Console\Commands\Integrations;

use App\Jobs\Integrations\CheckConnectedAccountJob;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Queue a check of every connected account not checked recently, leaving out the ones already waiting to be reconnected. */
#[Signature('connectors:check {--hours=24 : Re-check accounts not checked within this many hours}')]
#[Description('Queue a check for connected accounts not checked recently')]
final class CheckConnectedAccountsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $count = 0;

        ConnectorCredential::query()
            ->with('connector')
            ->whereHas('connector', fn (Builder $query): Builder => $query->where('is_active', true))
            ->where(fn (Builder $query): Builder => $query->whereNull('last_tested_at')->orWhere('last_tested_at', '<', now()->subHours((int) $this->option('hours'))))
            ->each(function (ConnectorCredential $credential) use (&$count): void {
                if (isset($credential->data['refresh_rejected_at']) || ($credential->isExpired() && ! $credential->canRefresh())) {
                    return;
                }

                dispatch(new CheckConnectedAccountJob($credential->id));
                $count++;
            });

        $this->components->info("Queued {$count} account checks.");

        return self::SUCCESS;
    }
}
