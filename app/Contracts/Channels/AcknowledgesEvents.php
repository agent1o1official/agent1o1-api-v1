<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\InboundMessage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A driver whose service expects a particular answer to a webhook call, such as TwiML or an interaction callback. */
interface AcknowledgesEvents
{
    /**
     * Answer the call that carried these messages.
     *
     * @param  list<InboundMessage>  $messages
     */
    public function acknowledge(Request $request, array $messages): Response;
}
