<?php

declare(strict_types=1);

namespace App\Data\Integrations;

use Illuminate\Http\Client\Response;

/** The result of checking a connected account: whether it works, a message, who it signed in as, and whether only reconnecting will fix it. */
final readonly class AccountCheck
{
    public function __construct(
        public bool $ok,
        public string $message,
        public ?string $account = null,
        public bool $rejected = false,
    ) {}

    /** Read the result from the app's answer to an identity request. */
    public static function fromResponse(Response $response, string $appName, mixed $account = null): self
    {
        if ($response->status() === 401 || $response->status() === 403) {
            return self::rejected($appName);
        }

        if (! $response->successful()) {
            return new self(false, "{$appName} didn't respond as expected (HTTP {$response->status()}). Try again in a moment.");
        }

        return new self(true, "Connected to {$appName}.", is_scalar($account) && (string) $account !== '' ? (string) $account : null);
    }

    /** Make the result for an account the app refused. */
    public static function rejected(string $appName): self
    {
        return new self(false, "{$appName} rejected this account's access. Reconnect it to keep it working.", rejected: true);
    }

    /**
     * Get the result as the API returns it.
     *
     * @return array{ok: bool, message: string, account: ?string}
     */
    public function toArray(): array
    {
        return ['ok' => $this->ok, 'message' => $this->message, 'account' => $this->account];
    }
}
