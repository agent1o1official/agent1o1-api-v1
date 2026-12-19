<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Actions\Integrations\TestConnectedAccount;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;

/** Check one connected account in the background, before something that needs it trips over it. */
#[Tries(1)]
final class CheckConnectedAccountJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $credentialId) {}

    /** Execute the job; an account removed meanwhile is skipped. */
    public function handle(TestConnectedAccount $testConnectedAccount): void
    {
        $credential = ConnectorCredential::query()->with(['connector', 'workspace'])->find($this->credentialId);

        if ($credential !== null) {
            $testConnectedAccount->handle($credential);
        }
    }
}
