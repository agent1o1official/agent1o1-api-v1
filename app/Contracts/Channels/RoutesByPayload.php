<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Channels\ChannelAccount;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A driver for a platform app many workspaces install, sending every event to one URL that names its account in the payload. */
interface RoutesByPayload
{
    /**
     * Answer the platform's verification call to the shared URL, or null when the request is an event.
     *
     * @throws InvalidChannelSignature
     */
    public function platformHandshake(Request $request): ?Response;

    /** Find the account an event is for. */
    public function accountFor(Request $request): ?ChannelAccount;
}
