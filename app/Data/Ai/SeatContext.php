<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Enums\Ai\PlatformKeyUsage;

/**
 * What one member's AI calls in a workspace may run on: the key policy, the working keys, and the model preferences.
 */
final readonly class SeatContext
{
    /**
     * @param  list<CredentialRef>  $credentials  working keys, personal before team, defaults first
     * @param  array<string, SourcePreference>  $preferences  by catalogue model id
     */
    public function __construct(
        public string $workspaceId,
        public ?string $userId,
        public PlatformKeyUsage $platformUsage,
        public bool $allowPersonalKeys,
        public bool $teamKeysCoverPersonalAssistants,
        public array $credentials,
        public array $preferences,
    ) {}

    /** Get the workspace's preference for a model, if any. */
    public function preferenceFor(string $catalogId): ?SourcePreference
    {
        return $this->preferences[$catalogId] ?? null;
    }

    /**
     * Get the keys a call may use for some providers.
     *
     * A personal call (an assistant of one member) uses only their personal keys,
     * unless the workspace lets team keys cover personal assistants.
     *
     * @param  list<string>  $providers
     *
     * @return list<CredentialRef>
     */
    public function candidates(array $providers, bool $personalCall): array
    {
        $includeTeam = ! $personalCall || $this->teamKeysCoverPersonalAssistants;
        $userId = $this->allowPersonalKeys ? $this->userId : null;

        return array_values(array_filter($this->credentials, fn (CredentialRef $credential): bool => in_array($credential->provider, $providers, true)
            && ($credential->personal ? $userId !== null && $credential->ownerId === $userId : $includeTeam)));
    }
}
