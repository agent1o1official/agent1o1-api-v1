<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Audit\AuditChainVerifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Check the audit log's chain end to end, failing and alerting when anything was removed, changed or slipped in; run daily. */
#[Signature('super-admin:audit-verify {--expect-hash= : The head hash you recorded earlier}')]
#[Description('Check that the super admin audit log has not been tampered with')]
final class VerifyAuditLogCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(AuditChainVerifier $verifier, SecurityAlerter $alerter): int
    {
        if (! $this->superAdminEnabled()) {
            return self::FAILURE;
        }

        $expected = $this->option('expect-hash');
        $result = $verifier->verify(is_string($expected) && $expected !== '' ? $expected : null);
        $this->line("Checked {$result['checked']} entries.");

        if ($result['break'] === null) {
            $this->components->info('The audit log is intact.');
            $this->line('head: '.($result['head_sequence'] ?? '-').' '.($result['head_hash'] ?? ''));

            return self::SUCCESS;
        }

        $this->components->error($result['break']['message']);
        $alerter->raise('audit_tampering', 'The Super Admin audit log failed its integrity check: '.$result['break']['message'], ['reason' => $result['break']['reason'], 'sequence' => $result['break']['sequence']]);

        return self::FAILURE;
    }
}
