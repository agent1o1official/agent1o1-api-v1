<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Ai\PlatformKeyUsage;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Workspaces\Workspace;

/** Change how a workspace may use the platform's AI keys and members' own. */
final readonly class UpdateAiKeyPolicy
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * Save the settings given.
     *
     * @param  array{platform_usage?: PlatformKeyUsage, allow_personal_keys?: bool, team_keys_cover_personal_assistants?: bool}  $settings
     */
    public function handle(Workspace $workspace, array $settings): WorkspaceAiKeyPolicy
    {
        $policy = WorkspaceAiKeyPolicy::query()->updateOrCreate(['workspace_id' => $workspace->id], $settings);

        $this->audit->handle($workspace, AuditAction::AiKeyPolicyUpdated, null, ['platform_usage' => $policy->platform_usage->value, 'allow_personal_keys' => $policy->allow_personal_keys]);

        return $policy;
    }
}
