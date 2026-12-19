<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Ai\ConnectedAiCredential;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiProviderKeyChecker;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Add a workspace's own AI provider key, after checking it with the provider.
 *
 * A key the provider refuses isn't saved; one that couldn't be checked yet is
 * saved and checked again later. The first key of its kind becomes the default.
 */
final readonly class StoreAiProviderKey
{
    public function __construct(
        private AiProviderKeyChecker $checker,
        private AiProviderSettings $settings,
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Check and save the key.
     *
     * @return array{credential: AiProviderCredential, message: string}
     *
     * @throws ValidationException when the provider isn't offered, personal keys are off, or the provider refuses the key
     */
    public function handle(Workspace $workspace, User $user, string $provider, ConnectorCredentialScope $scope, ConnectedAiCredential $connected, ?string $name = null, bool $makeDefault = false): array
    {
        if (! $this->settings->byokEnabled($provider)) {
            throw ValidationException::withMessages(['execution_provider' => $this->settings->disabledMessage($provider)]);
        }

        if ($scope === ConnectorCredentialScope::Personal && ! WorkspaceAiKeyPolicy::forWorkspace($workspace->id)->allow_personal_keys) {
            throw ValidationException::withMessages(['scope' => 'Personal keys are turned off in this workspace. Ask an admin to add a team key.']);
        }

        $result = $this->checker->check($provider, $connected->apiKey);

        if ($result->rejected) {
            throw ValidationException::withMessages(['api_key' => $result->message]);
        }

        $credential = AiProviderCredential::query()->create([
            'workspace_id' => $workspace->id,
            'created_by' => $user->id,
            'execution_provider' => $provider,
            'scope' => $scope,
            'name' => $name,
            'data' => $connected->data(),
            'auth_method' => $connected->authMethod,
            'token_expires_at' => $connected->expiresAt,
            'key_hint' => AiProviderCredential::hintFor($connected->apiKey),
            'validation_status' => $result->ok ? AiProviderCredentialStatus::Valid : AiProviderCredentialStatus::Unvalidated,
            'validation_message' => Str::limit($result->message, 497),
            'last_validated_at' => now(),
        ]);

        if ($makeDefault || ! $credential->groupHasDefault()) {
            $credential->markAsDefault();
        }

        $this->recordAuditEvent->handle($workspace, AuditAction::AiProviderCredentialCreated, $credential, ['execution_provider' => $provider, 'scope' => $scope->value]);

        return ['credential' => $credential, 'message' => $result->message];
    }
}
