<?php

declare(strict_types=1);

namespace App\Services\Integrations\Options;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;

/** What a list of choices is loaded for: who asks, the node's settings so far, the account, and the search. */
final readonly class NodeOptionsQuery
{
    public ?string $search;

    public ?string $cursor;

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $credentialData
     */
    public function __construct(
        public Workspace $workspace,
        public User $user,
        public array $config,
        public ?string $token = null,
        ?string $search = null,
        ?string $cursor = null,
        public array $credentialData = [],
    ) {
        $search = $search !== null ? trim($search) : null;
        $this->search = $search !== '' ? $search : null;
        $this->cursor = $cursor !== null && $cursor !== '' ? $cursor : null;
    }

    /** Get a setting as text, or the default when it is empty. */
    public function configString(string $key, ?string $default = null): ?string
    {
        $value = $this->config[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
    }

    /** Determine whether any of the texts matches the search; with no search, everything matches. */
    public function matches(string ...$haystacks): bool
    {
        if ($this->search === null) {
            return true;
        }

        return array_any($haystacks, fn (string $haystack): bool => mb_stripos($haystack, $this->search) !== false);
    }
}
