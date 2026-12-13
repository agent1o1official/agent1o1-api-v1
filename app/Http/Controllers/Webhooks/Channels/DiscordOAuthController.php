<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Channels;

use App\Actions\Channels\InstallDiscordApp;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Http\Controllers\Controller;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** Finish installing the platform Discord app, then send the member back to the app with the outcome. */
final class DiscordOAuthController extends Controller
{
    /** Handle Discord's redirect. */
    public function __invoke(Request $request, InstallDiscordApp $install): RedirectResponse
    {
        try {
            $state = Crypt::decrypt(Cast::string($request->query('state')));
        } catch (DecryptException) {
            abort(400, 'Invalid install link.');
        }

        abort_if(! is_array($state) || Cast::int($state['expires'] ?? 0) < time(), 400, 'This install link has expired. Start again from the app.');

        $workspace = Workspace::query()->find(Cast::string($state['workspace_id'] ?? null));
        $user = User::query()->find(Cast::string($state['user_id'] ?? null));
        $back = config()->string('app.frontend_url')."/{$workspace?->id}/settings/channels";

        if (! $workspace instanceof Workspace || ! $user instanceof User || ! $request->filled('code')) {
            return redirect()->away("{$back}?discord=cancelled");
        }

        try {
            $install->handle($workspace, $user, $request->string('code')->toString(), route('hooks.channels.discord-oauth'));
        } catch (ChannelConnectFailed $exception) {
            return redirect()->away("{$back}?discord=".(str_contains($exception->getMessage(), 'another workspace') ? 'taken' : 'failed'));
        }

        return redirect()->away("{$back}?discord=connected");
    }
}
