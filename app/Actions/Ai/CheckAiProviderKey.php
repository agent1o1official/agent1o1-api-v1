<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Data\Ai\KeyCheck;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Models\Ai\AiProviderCredential;
use App\Services\Ai\Connect\AiProviderTokenRefresher;
use App\Services\Ai\Providers\AiProviderKeyChecker;
use Illuminate\Support\Str;

/**
 * Check a stored AI provider key again and remember how it went; a key that has just stopped working is alerted.
 *
 * A one-click connection about to expire is renewed first.
 */
final readonly class CheckAiProviderKey
{
    public function __construct(
        private AiProviderKeyChecker $checker,
        private AiProviderTokenRefresher $refresher,
        private AlertAiProviderKeyStoppedWorking $alert,
    ) {}

    /** Check the key. */
    public function handle(AiProviderCredential $credential): KeyCheck
    {
        $wasWorking = $credential->validation_status !== AiProviderCredentialStatus::Invalid;

        if ($credential->tokenExpiresWithin(60) && ! $this->refresher->refresh($credential)) {
            $credential->refresh();
            $rejected = $credential->validation_status === AiProviderCredentialStatus::Invalid;

            if ($rejected && $wasWorking) {
                $this->alert->handle($credential);
            }

            return new KeyCheck(false, $rejected, $rejected ? (string) $credential->validation_message : "Couldn't reach the provider to renew the connection. We'll try again shortly.");
        }

        $result = $this->checker->check($credential->execution_provider, $credential->apiKey());

        $credential->forceFill([
            'validation_status' => match (true) {
                $result->ok => AiProviderCredentialStatus::Valid,
                $result->rejected => AiProviderCredentialStatus::Invalid,
                default => $credential->validation_status,
            },
            'validation_message' => Str::limit($result->message, 497),
            'last_validated_at' => now(),
        ])->save();

        if ($result->rejected && $wasWorking) {
            $this->alert->handle($credential);
        }

        return $result;
    }
}
