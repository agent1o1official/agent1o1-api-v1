<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\VerifyEmail;
use App\Http\Controllers\Controller;
use App\Models\Auth\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Verify emails from the link in the verification email.
 *
 * The link is opened from a mail client, so it lands on the frontend with a status instead of answering JSON.
 */
final class VerifyEmailController extends Controller
{
    /** Verify the email and send the person to the frontend. */
    public function show(Request $request, string $id, string $hash, VerifyEmail $verifyEmail): RedirectResponse
    {
        $user = User::query()->find($id);

        $status = match (true) {
            ! $request->hasValidSignature() => 'expired',
            $user === null || ! hash_equals(hash('sha256', $user->getEmailForVerification()), $hash) => 'invalid',
            $user->hasVerifiedEmail() => 'already-verified',
            default => 'verified',
        };

        if ($status === 'verified') {
            $verifyEmail->handle($user);
        }

        return redirect()->away(config()->string('app.frontend_url').'/verify-email?'.http_build_query(['status' => $status]));
    }
}
