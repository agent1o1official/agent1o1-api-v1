<?php

declare(strict_types=1);

namespace App\Jobs\Ai;

use App\Actions\Ai\CheckAiProviderKey;
use App\Models\Ai\AiProviderCredential;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Check one stored AI provider key again in the background. */
final class CheckAiProviderKeyJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $credentialId,
    ) {}

    /** Execute the job; a key removed meanwhile is skipped. */
    public function handle(CheckAiProviderKey $checkAiProviderKey): void
    {
        $credential = AiProviderCredential::query()->find($this->credentialId);

        if ($credential !== null) {
            $checkAiProviderKey->handle($credential);
        }
    }
}
