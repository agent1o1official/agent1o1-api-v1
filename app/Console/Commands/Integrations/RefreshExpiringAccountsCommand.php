<?php

declare(strict_types=1);

namespace App\Console\Commands\Integrations;

use App\Jobs\Integrations\RefreshConnectedAccountJob;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Queue a token refresh for every connected account whose tokens run out soon, leaving out the ones waiting to be reconnected. */
#[Signature('connectors:refresh-expiring {--minutes=10 : Refresh tokens that run out within this many minutes}')]
#[Description('Refresh connected accounts whose tokens run out soon')]
final class RefreshExpiringAccountsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $count = 0;

        ConnectorCredential::query()
            ->with('connector')
            ->whereHas('connector', fn (Builder $query): Builder => $query->where('is_active', true))
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now()->subDay(), now()->addMinutes((int) $this->option('minutes'))])
            ->each(function (ConnectorCredential $credential) use (&$count): void {
                if (isset($credential->data['refresh_rejected_at']) || ! $credential->canRefresh()) {
                    return;
                }

                dispatch(new RefreshConnectedAccountJob($credential->id));
                $count++;
            });

        $this->components->info("Queued {$count} token refreshes.");

        return self::SUCCESS;
    }
}
