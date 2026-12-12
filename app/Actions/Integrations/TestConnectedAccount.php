<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\AccountChecker;
use Illuminate\Support\Str;

/** Check that a connected account still works, and remember the result on it. */
final readonly class TestConnectedAccount
{
    public function __construct(
        private AccountChecker $checker,
    ) {}

    /** Check the account and record when, how it went, and who it signs in as. */
    public function handle(ConnectorCredential $credential): AccountCheck
    {
        $result = $this->checker->check($credential);

        $credential->forceFill([
            'last_tested_at' => now(),
            'last_test_ok' => $result->ok,
            'last_test_message' => Str::limit($result->message, 497),
            'account_label' => $result->account ?? $credential->account_label,
        ])->saveQuietly();

        return $result;
    }
}
