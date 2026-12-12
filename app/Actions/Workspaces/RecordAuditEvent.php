<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Data\Auth\Caller;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\User;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;

/**
 * Write an entry to a workspace's audit trail.
 *
 * The actor is the signed-in user, the API key on the public API, or "system" outside a request.
 */
final readonly class RecordAuditEvent
{
    /**
     * Record the action; metadata holds names and ids only, never a secret.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function handle(Workspace $workspace, AuditAction $action, ?Model $subject = null, array $metadata = []): AuditLog
    {
        $user = Auth::user();
        $apiKeyName = Context::get('api_key_name');
        $caller = Caller::current();

        return AuditLog::query()->create([
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user instanceof User ? $user->getKey() : null,
            'actor_label' => match (true) {
                $user instanceof User => $user->email,
                is_string($apiKeyName) => "api_key:{$apiKeyName}",
                default => 'system',
            },
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $caller->ipAddress,
            'user_agent' => $caller->userAgent === null ? null : mb_substr($caller->userAgent, 0, 255),
        ]);
    }
}
