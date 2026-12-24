<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The public door a provider delivers events to: it checks them, answers handshakes, and pulls the events out, doing nothing slow. */
interface ProviderIngress
{
    /** Get the provider key in its URL. */
    public function provider(): string;

    /** Determine whether the request really comes from the provider. */
    public function verify(Request $request): bool;

    /**
     * Get the reply to a request that isn't a delivery, such as a URL check, or null for a delivery.
     *
     * @return array<string, mixed>|Response|null
     */
    public function handshake(Request $request): array|Response|null;

    /**
     * Get the events in a delivery.
     *
     * @return list<array{event_id: string, event_type: string, routing_key: ?string, payload: array<string, mixed>}>
     */
    public function events(Request $request): array;
}
