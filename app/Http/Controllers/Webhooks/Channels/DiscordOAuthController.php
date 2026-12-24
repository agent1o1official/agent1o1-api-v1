<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Channels;

use App\Data\Channels\PendingChannelInstall;
use App\Enums\Channels\ChannelKind;
use App\Http\Controllers\Controller;
use App\Services\Channels\ChannelInstalls;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Send whoever comes back from Discord's consent screen to the app, which finishes the install signed in.
 *
 * Nothing is installed here: this request doesn't say who is making it, and the link may have been sent to someone else.
 */
final class DiscordOAuthController extends Controller
{
    /** Handle Discord's redirect. */
    public function __invoke(Request $request, ChannelInstalls $installs): RedirectResponse
    {
        $state = Cast::string($request->query('state'));
        $code = Cast::string($request->query('code'));
        $pending = $installs->find($state);
        abort_if(! $pending instanceof PendingChannelInstall || $pending->kind !== ChannelKind::Discord, 400, 'This install link has expired. Start again from the app.');

        $path = $code !== ''
            ? '/oauth/channel-complete?'.http_build_query(['state' => $state, 'code' => $code])
            : $pending->returnPath('cancelled');

        return redirect()->away(config()->string('app.frontend_url').$path);
    }
}
