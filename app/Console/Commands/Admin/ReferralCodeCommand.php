<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\ManagesReferrals;
use App\Models\Auth\User;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Growth\ReferralAdmin;
use App\Services\Admin\Growth\ReferralFields;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Show or change one member's referral code, as the admin panel does. */
#[Signature('referrals:code
    {code : The code, or its owner\'s email}
    {--set=* : code, program, is_active, max_uses, expires_at or rule_multiplier as key=value}
    {--reason= : Why, for the audit log}')]
#[Description('Show or change a member\'s referral code (audited)')]
final class ReferralCodeCommand extends Command
{
    use ManagesReferrals;

    /** Execute the console command. */
    public function handle(ReferralAdmin $admin, ReferralCodes $codes): int
    {
        return $this->attempt(function () use ($admin, $codes): bool {
            $code = $this->find($codes, $this->named('code') ?? '');

            if (! $code instanceof ReferralCode) {
                return $this->refuse('No referral code or member matches that.');
            }

            if ($this->option('set') !== [] && ! $this->change($admin, $code)) {
                return false;
            }

            $this->show($code->refresh());

            return true;
        });
    }

    /** Change the code, taking a programme by its name too. */
    private function change(ReferralAdmin $admin, ReferralCode $code): bool
    {
        $settings = $this->settings($this->option('set'));

        if (isset($settings['program'])) {
            $program = is_string($settings['program']) || is_int($settings['program']) ? $this->findProgram((string) $settings['program']) : null;

            if (! $program instanceof ReferralProgram) {
                return false;
            }

            $settings['program_id'] = $program->id;
        } elseif (array_key_exists('program', $settings)) {
            $settings['program_id'] = null;
        }

        unset($settings['program']);

        // Words that are all digits read as a number.
        if (isset($settings['code']) && is_int($settings['code'])) {
            $settings['code'] = (string) $settings['code'];
        }

        $changes = $this->validated($settings, ReferralFields::code());
        $words = $changes['code'] ?? null;
        unset($changes['code']);
        $admin->updateCode(null, $code, is_string($words) ? $words : null, $changes, $this->reason());
        $this->components->info('Code updated.');

        return true;
    }

    /** Find a code by its words, or by its owner's email. */
    private function find(ReferralCodes $codes, string $key): ?ReferralCode
    {
        if (! str_contains($key, '@')) {
            return ReferralCode::query()->where('code', Str::upper($key))->first();
        }

        $user = User::query()->where('email', Str::lower($key))->first();

        return $user instanceof User ? $codes->for($user) : null;
    }

    /** Show the code. */
    private function show(ReferralCode $code): void
    {
        $this->table(['Field', 'Value'], [
            ['Code', $code->code],
            ['Owner', "{$code->user->name} <{$code->user->email}>"],
            ['Programme', $code->program->name ?? 'the live one'],
            ['Multiplier', "x{$code->rule_multiplier}"],
            ['Limit', $code->max_uses ?? 'none'],
            ['Visits', $code->visits],
            ['Expires', $code->expires_at?->toDateString() ?? 'never'],
            ['Works', $code->isUsable() && $code->is_active ? 'yes' : 'no'],
        ]);
    }
}
