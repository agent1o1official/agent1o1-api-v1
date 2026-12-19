<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Exceptions\Billing\ReferralRefused;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Join a new account to the link it came from. */
final readonly class ReferralClaimController
{
    /**
     * Join it; a link that doesn't count gets the same answer, so the checks can't be probed.
     *
     * @throws ReferralRefused
     */
    public function store(Request $request, #[CurrentUser] User $user, Referrals $referrals): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:32'], 'source' => ['sometimes', 'array:utm_source,utm_medium,utm_campaign,landing_url'], 'source.*' => ['nullable', 'string', 'max:500']]);

        /** @var array<string, mixed> $source */
        $source = $request->array('source');
        $referrals->claim($user, $request->string('code')->toString(), array_filter($source));

        return ApiResponse::created(null, 'Welcome! Your invitation was saved.');
    }
}
