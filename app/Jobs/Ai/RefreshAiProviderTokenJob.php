<?php

declare(strict_types=1);

namespace App\Jobs\Ai;

use App\Actions\Ai\AlertAiProviderKeyStoppedWorking;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Models\Ai\AiProviderCredential;
use App\Services\Ai\Connect\AiProviderTokenRefresher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Renew a one-click AI provider connection before it runs out; one that can't be renewed is alerted. */
final class RefreshAiProviderTokenJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $credentialId,
    ) {}

    /** Execute the job. */
    public function handle(AiProviderTokenRefresher $refresher, AlertAiProviderKeyStoppedWorking $alert): void
    {
        $credential = AiProviderCredential::query()->find($this->credentialId);

        if ($credential === null || $refresher->refresh($credential)) {
            return;
        }

        if ($credential->refresh()->validation_status === AiProviderCredentialStatus::Invalid) {
            $alert->handle($credential);
        }
    }
}
