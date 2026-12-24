<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\ConfirmEmailChange;
use App\Http\Controllers\Controller;
use App\Models\Auth\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Confirm email changes from the link sent to the new address.
 *
 * Signed instead of signed-in: the link is opened from the new mailbox, often not the browser holding the session.
 */
final class ConfirmEmailChangeController extends Controller
{
    /** Apply the email change and send the person to the frontend. */
    public function show(Request $request, string $id, string $hash, ConfirmEmailChange $confirmEmailChange): RedirectResponse
    {
        $user = User::query()->find($id);

        $status = match (true) {
            ! $request->hasValidSignature() => 'expired',
            $user === null => 'invalid',
            default => 'confirmed',
        };

        if ($status === 'confirmed') {
            try {
                $confirmEmailChange->handle($user, $hash);
            } catch (ValidationException) {
                $status = 'invalid';
            }
        }

        return redirect()->away(config()->string('app.frontend_url').'/settings/account?'.http_build_query(['email_change' => $status]));
    }
}
