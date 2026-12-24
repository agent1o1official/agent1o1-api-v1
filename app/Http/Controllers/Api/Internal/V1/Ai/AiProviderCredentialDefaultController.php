<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ai\AiProviderCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiKeyPermissions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Choose the key used for a provider among keys of the same scope. */
final class AiProviderCredentialDefaultController extends Controller
{
    /** Make the key its provider's default. */
    public function store(Workspace $workspace, AiProviderCredential $aiProviderCredential, #[CurrentUser] User $user, AiKeyPermissions $permissions, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        $permissions->authorizeManage($workspace, $aiProviderCredential, $user);

        $aiProviderCredential->markAsDefault();
        $recordAuditEvent->handle($workspace, AuditAction::AiProviderCredentialDefaultChanged, $aiProviderCredential, ['execution_provider' => $aiProviderCredential->execution_provider, 'scope' => $aiProviderCredential->scope->value]);

        return ApiResponse::success(['ai_provider_credential' => AiProviderCredentialResource::make($aiProviderCredential)], 'Default AI provider key set.');
    }
}
