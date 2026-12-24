<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\AiProviderCredential;

/** Remove an AI provider key; it can be restored, and the oldest remaining key of its kind becomes the default. */
final readonly class DeleteAiProviderKey
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Delete it softly. */
    public function handle(AiProviderCredential $credential): void
    {
        $credential->delete();

        if ($credential->is_default) {
            $credential->siblings()->oldest()->first()?->markAsDefault();
        }

        $this->recordAuditEvent->handle($credential->workspace, AuditAction::AiProviderCredentialDeleted, $credential, ['execution_provider' => $credential->execution_provider]);
    }
}
