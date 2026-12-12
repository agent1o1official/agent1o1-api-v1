<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Model;

/**
 * What an AI call is for: the workspace and member, the catalogue model or the provider, and what it is charged against.
 *
 * Name a catalogue model for text calls, or a provider (and its model id)
 * for embeddings and images. A call with charge off is only logged, for
 * work billed some other way, such as a workflow step.
 */
final readonly class AiCallRequest
{
    public function __construct(
        public Workspace $workspace,
        public string $feature,
        public ?string $userId = null,
        public ?string $model = null,
        public ?string $provider = null,
        public ?string $providerModel = null,
        public ?Model $chargedFor = null,
        public ?string $reason = null,
        public bool $charge = true,
        public bool $personal = false,
        public ?SourcePreference $preference = null,
        public ?string $runId = null,
        public ?Model $subject = null,
    ) {}
}
