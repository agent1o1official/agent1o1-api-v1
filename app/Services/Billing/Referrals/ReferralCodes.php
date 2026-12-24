<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Data\Billing\ReferralVisitDetails;
use App\Exceptions\Billing\ReferralRefused;
use App\Models\Auth\User;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralVisit;
use App\Models\Billing\ReferralVisitDay;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Members' link codes: made on first look, changed to words of their own when free. */
final readonly class ReferralCodes
{
    public const string PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]{2,30}[A-Za-z0-9]$/';

    /** Get a member's code. */
    public function for(User $user): ReferralCode
    {
        $existing = ReferralCode::query()->where('user_id', $user->id)->first();

        if ($existing instanceof ReferralCode) {
            return $existing;
        }

        do {
            $code = Str::upper(Str::random(8));
        } while (ReferralCode::query()->where('code', $code)->exists());

        return ReferralCode::query()->createOrFirst(['user_id' => $user->id], ['code' => $code]);
    }

    /** Count a visit to the link, in its running total and in today's count, and keep where it came from when told. */
    public function recordVisit(ReferralCode $code, ?ReferralVisitDetails $details = null): void
    {
        $code->increment('visits');

        if ($details instanceof ReferralVisitDetails) {
            ReferralVisit::query()->create([
                'referral_code_id' => $code->id,
                'visitor_id' => $details->visitorId,
                'landing_url' => $details->landingUrl,
                'referrer_url' => $details->referrerUrl,
                'utm_source' => $details->utmSource,
                'utm_medium' => $details->utmMedium,
                'utm_campaign' => $details->utmCampaign,
                'ip_hash' => $details->ip === null ? null : hash_hmac('sha256', $details->ip, config()->string('app.key')),
            ]);
        }

        ReferralVisitDay::query()->upsert(
            [['id' => (string) Str::uuid7(), 'referral_code_id' => $code->id, 'day' => today()->toDateString(), 'visits' => 1, 'created_at' => now(), 'updated_at' => now()]],
            ['referral_code_id', 'day'],
            ['visits' => DB::raw('referral_visit_days.visits + 1'), 'updated_at' => now()],
        );
    }

    /** Find a code someone typed or followed that new sign-ups may still join through. */
    public function find(string $code): ?ReferralCode
    {
        $found = ReferralCode::query()->with(['user', 'program'])->where('code', Str::upper(trim($code)))->where('is_active', true)->first();

        return $found?->isUsable() === true ? $found : null;
    }

    /** Get the programme a code's sign-ups join: its own while that one runs, otherwise the live one. */
    public function programFor(ReferralCode $code): ?ReferralProgram
    {
        return $code->program?->isLive() === true ? $code->program : ReferralProgram::live();
    }

    /** Get the link that carries a code. */
    public function link(ReferralCode $code): string
    {
        return rtrim(config()->string('app.frontend_url'), '/').'/signup?'.http_build_query(['ref' => $code->code]);
    }

    /**
     * Change a member's code to words of their own; links with the old one stop working. A member may do it once; an operator any time.
     *
     * @throws ReferralRefused
     */
    public function rename(ReferralCode $code, string $words, bool $byMember = false): void
    {
        $words = Str::upper($words);

        if ($words === $code->code) {
            return;
        }

        if ($byMember && $code->custom_code_set_at !== null) {
            throw new ReferralRefused('You have already chosen your own link.');
        }

        if (ReferralCode::query()->where('code', $words)->whereKeyNot($code->id)->exists()) {
            throw new ReferralRefused('That code is already taken. Pick another.');
        }

        $code->update(['code' => $words, ...($byMember ? ['custom_code_set_at' => now()] : [])]);
    }

    /** Get the workspace a person's rewards go to: the one they chose, else one they own; none while they own none. */
    public function rewardWorkspace(User $user): ?Workspace
    {
        $owned = Workspace::query()->where('owner_id', $user->id);
        $chosen = ReferralCode::query()->where('user_id', $user->id)->value('reward_workspace_id');

        return (is_string($chosen) ? (clone $owned)->find($chosen) : null) ?? (clone $owned)->find($user->current_workspace_id) ?? $owned->oldest()->first();
    }
}
