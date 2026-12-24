<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Auth\User;
use App\Services\Ai\Providers\AiKeyPermissions;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show an AI provider key; only its hint is ever shown, never the key.
 *
 * @mixin AiProviderCredential
 */
final class AiProviderCredentialResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $settings = resolve(AiProviderSettings::class);
        $enabled = $settings->byokEnabled($this->execution_provider);
        $user = $request->user();

        return [
            'id' => $this->id,
            // The page a provider sends people back to after signing in sits outside any workspace, so it needs to know which one to return to.
            'workspace_id' => $this->workspace_id,
            'execution_provider' => $this->execution_provider,
            'provider_label' => $settings->label($this->execution_provider),
            'scope' => $this->scope->value,
            'is_default' => $this->is_default,
            'name' => $this->name,
            'key_hint' => $this->key_hint,
            'auth_method' => $this->auth_method->value,
            'token_expires_at' => $this->token_expires_at,
            'validation_status' => $this->validation_status->value,
            'validation_message' => $this->validation_message,
            'last_validated_at' => $this->last_validated_at,
            'last_used_at' => $this->last_used_at,
            'provider_disabled' => ! $enabled,
            'provider_disabled_message' => $enabled ? null : $settings->disabledMessage($this->execution_provider),
            'ignored_by_policy' => $this->scope === ConnectorCredentialScope::Personal && ! WorkspaceAiKeyPolicy::forWorkspace($this->workspace_id)->allow_personal_keys,
            'can_manage' => $user instanceof User && resolve(AiKeyPermissions::class)->mayManage($this->workspace, $user, $this->scope),
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
