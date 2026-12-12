<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Illuminate\Support\Facades\Context;

/** The address and device a request came from. */
final readonly class Caller
{
    public function __construct(
        public ?string $ipAddress,
        public ?string $userAgent,
    ) {}

    /** Get the caller of the current request, as ShareRequestContext shared it. */
    public static function current(): self
    {
        $ipAddress = Context::get('ip_address');
        $userAgent = Context::get('user_agent');

        return new self(
            ipAddress: is_string($ipAddress) ? $ipAddress : null,
            userAgent: is_string($userAgent) ? $userAgent : null,
        );
    }
}
