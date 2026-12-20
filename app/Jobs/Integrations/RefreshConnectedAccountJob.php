<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Actions\Integrations\RefreshConnectedAccount;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/** Renew one connected account's tokens in the background before they run out, trying again when the provider is down or busy. */
#[Tries(3)]
#[Backoff(30, 120, 300)]
final class RefreshConnectedAccountJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public readonly string $credentialId) {}

    /** Execute the job; an account removed meanwhile is skipped. */
    public function handle(RefreshConnectedAccount $refreshConnectedAccount): void
    {
        $credential = ConnectorCredential::query()->with('connector')->find($this->credentialId);

        if ($credential !== null) {
            $refreshConnectedAccount->handle($credential);
        }
    }
}
