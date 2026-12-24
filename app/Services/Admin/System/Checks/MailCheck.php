<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;

/** Check mail goes somewhere real in production. */
final readonly class MailCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'mail';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $mailer = config()->string('mail.default');

        return app()->isProduction() && in_array($mailer, ['log', 'array'], true)
            ? ['status' => self::DOWN, 'message' => "Mail is only written to the {$mailer} driver, so nobody receives it."]
            : ['status' => self::HEALTHY, 'message' => 'Mail is set up.', 'details' => ['mailer' => $mailer]];
    }
}
