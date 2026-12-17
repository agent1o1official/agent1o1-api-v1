<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Enums\Notifications\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Switch one event's email off without signing in: straight from the List-Unsubscribe header (RFC 8058), or from the
 * email's Unsubscribe link, which opens a page to confirm on, as mail scanners open links by themselves.
 *
 * The URL's signature is the authentication.
 */
final class UnsubscribeController extends Controller
{
    /** Show the page to confirm on. */
    public function show(Request $request): View|Response
    {
        $event = NotificationType::tryFrom($request->string('event')->toString());

        if ($event === null || $event->definition()->mandatory) {
            return response('Nothing to unsubscribe from.', 422);
        }

        return view('notifications.unsubscribe', ['label' => $event->label(), 'unsubscribed' => false, 'formUrl' => $request->fullUrl()]);
    }

    /** Turn the event's email off for the user. */
    public function store(Request $request, User $user, UpdateNotificationPreferences $updateNotificationPreferences): View|Response
    {
        $event = NotificationType::tryFrom($request->string('event')->toString());

        if ($event === null || $event->definition()->mandatory) {
            return response('Nothing to unsubscribe from.', 422);
        }

        $workspace = $request->filled('workspace') ? Workspace::query()->find($request->string('workspace')->toString()) : null;
        $updateNotificationPreferences->handle($user, $workspace, [['key' => $event->value, 'email' => false]]);

        return view('notifications.unsubscribe', ['label' => $event->label(), 'unsubscribed' => true, 'formUrl' => $request->fullUrl()]);
    }
}
