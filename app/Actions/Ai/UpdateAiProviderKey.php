<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Ai\AiProviderAuthMethod;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\AiProviderCredential;
use App\Services\Ai\Providers\AiProviderKeyChecker;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Rename an AI provider key, or replace it with a new key, checked first. */
final readonly class UpdateAiProviderKey
{
    public function __construct(
        private AiProviderKeyChecker $checker,
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Save the changes; a new key turns a one-click connection into a pasted key.
     *
     * @throws ValidationException when the provider refuses the new key
     */
    public function handle(AiProviderCredential $credential, ?string $name, ?string $apiKey): AiProviderCredential
    {
        $changes = $name === null ? [] : ['name' => $name];

        if ($apiKey !== null) {
            $apiKey = trim($apiKey);
            $result = $this->checker->check($credential->execution_provider, $apiKey);

            if ($result->rejected) {
                throw ValidationException::withMessages(['api_key' => $result->message]);
            }

            $changes = [
                ...$changes,
                'data' => ['api_key' => $apiKey],
                'auth_method' => AiProviderAuthMethod::ApiKey,
                'token_expires_at' => null,
                'key_hint' => AiProviderCredential::hintFor($apiKey),
                'validation_status' => $result->ok ? AiProviderCredentialStatus::Valid : AiProviderCredentialStatus::Unvalidated,
                'validation_message' => Str::limit($result->message, 497),
                'last_validated_at' => now(),
            ];
        }

        $credential->update($changes);
        $this->recordAuditEvent->handle($credential->workspace, AuditAction::AiProviderCredentialUpdated, $credential, ['fields' => array_keys(array_filter(['name' => $name, 'api_key' => $apiKey], fn (?string $value): bool => $value !== null))]);

        return $credential;
    }
}
