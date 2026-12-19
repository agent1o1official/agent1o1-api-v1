<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Email;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Throwable;

/** Check SMTP settings by logging in to the mail server. */
final readonly class SmtpAccountCheck implements ChecksAccount
{
    public function __construct(
        private SmtpMailer $mailer,
    ) {}

    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['smtp'];
    }

    /** Log in and out again, naming the account by its from address. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        try {
            $this->mailer->verify($credential->data);
        } catch (Throwable $exception) {
            return new AccountCheck(false, 'The mail server did not accept these settings: '.Str::limit($exception->getMessage(), 200));
        }

        return new AccountCheck(true, "Connected to {$credential->connector->name}.", Cast::string($credential->data['from_address'] ?? '') ?: null);
    }
}
