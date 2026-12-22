<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\ManagesReferrals;
use App\Models\Billing\ReferralBlockedDomain;
use App\Services\Admin\Growth\ReferralAdmin;
use App\Services\Admin\Growth\ReferralFields;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** List, block and unblock the email domains whose sign-ups never count as referrals. */
#[Signature('referrals:domain
    {action : list, add or remove}
    {domain? : The email domain}
    {--reason= : Why it is blocked}')]
#[Description('List, block or unblock email domains for referrals (audited)')]
final class ReferralDomainCommand extends Command
{
    use ManagesReferrals;

    /** Execute the console command. */
    public function handle(ReferralAdmin $admin): int
    {
        return $this->attempt(function () use ($admin): bool {
            $domain = ReferralFields::domain($this->named('domain') ?? '');

            return match ($this->named('action')) {
                'list' => $this->list(),
                'add' => $this->add($admin, $domain),
                'remove' => $this->remove($admin, $domain),
                default => $this->refuse('Unknown action. Use list, add or remove.'),
            };
        });
    }

    /** List them. */
    private function list(): bool
    {
        $this->table(['Domain', 'Reason'], ReferralBlockedDomain::query()->orderBy('domain')->get()->map(fn (ReferralBlockedDomain $blocked): array => [$blocked->getAttribute('domain'), $blocked->getAttribute('reason') ?? '-'])->all());

        return true;
    }

    /** Block one. */
    private function add(ReferralAdmin $admin, string $domain): bool
    {
        $this->validated(['domain' => $domain, 'reason' => $this->text('reason')], ReferralFields::blockedDomain());
        $admin->blockDomain(null, $domain, $this->text('reason'));
        $this->components->info("Blocked {$domain}.");

        return true;
    }

    /** Let one count again. */
    private function remove(ReferralAdmin $admin, string $domain): bool
    {
        $blocked = ReferralBlockedDomain::query()->where('domain', $domain)->first();

        if (! $blocked instanceof ReferralBlockedDomain) {
            return $this->refuse("\"{$domain}\" is not blocked.");
        }

        $admin->unblockDomain(null, $blocked);
        $this->components->info("Unblocked {$domain}.");

        return true;
    }
}
