<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Enums\Ai\ModelSourceKind;

/** Where a workspace wants a model's calls to run; strict means only there. */
final readonly class SourcePreference
{
    private function __construct(
        public ModelSourceKind $kind,
        public ?string $routeId = null,
        public ?string $provider = null,
        public bool $strict = false,
    ) {}

    /** Route automatically. */
    public static function automatic(): self
    {
        return new self(ModelSourceKind::Automatic);
    }

    /** Prefer one of the platform's routes. */
    public static function platform(string $routeId, bool $strict = false): self
    {
        return new self(ModelSourceKind::Platform, routeId: $routeId, strict: $strict);
    }

    /** Prefer the workspace's own key for a provider. */
    public static function ownKey(string $provider, bool $strict = false): self
    {
        return new self(ModelSourceKind::OwnKey, provider: $provider, strict: $strict);
    }

    /** Determine whether it routes automatically. */
    public function isAutomatic(): bool
    {
        return $this->kind === ModelSourceKind::Automatic;
    }
}
