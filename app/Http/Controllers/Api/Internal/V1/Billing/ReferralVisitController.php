<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Data\Billing\ReferralVisitDetails;
use App\Enums\Billing\ReferralRecipient;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Greet someone who followed a referral link, before they have an account. */
final readonly class ReferralVisitController
{
    /** Count the visit and keep where it came from, and say who invited them and what they get. */
    public function store(Request $request, ReferralCodes $codes): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'visitor_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'landing_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'referrer_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'utm_source' => ['sometimes', 'nullable', 'string', 'max:120'],
            'utm_medium' => ['sometimes', 'nullable', 'string', 'max:120'],
            'utm_campaign' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $code = $codes->find($request->string('code')->toString());
        $program = ReferralProgram::live();

        if (! $code instanceof ReferralCode || ! $program instanceof ReferralProgram) {
            return ApiResponse::success(['valid' => false]);
        }

        $codes->recordVisit($code, new ReferralVisitDetails(
            visitorId: $request->string('visitor_id')->toString() ?: null,
            landingUrl: $request->string('landing_url')->toString() ?: null,
            referrerUrl: $request->string('referrer_url')->toString() ?: null,
            utmSource: $request->string('utm_source')->toString() ?: null,
            utmMedium: $request->string('utm_medium')->toString() ?: null,
            utmCampaign: $request->string('utm_campaign')->toString() ?: null,
            ip: $request->ip(),
        ));

        return ApiResponse::success([
            'valid' => true,
            'invited_by' => Str::before(trim($code->user->name), ' '),
            'rewards' => $program->rules()->where('is_active', true)->where('recipient', ReferralRecipient::Referred)->orderBy('sort_order')->get()->map(fn (ReferralRule $rule): array => $rule->only(['name', 'trigger', 'reward', 'credits', 'days', 'amount_cents']))->all(),
        ]);
    }
}
