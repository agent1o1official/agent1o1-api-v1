<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** An ingress that must answer a delivery with more than "received", built from the request alone. */
interface RepliesToDelivery
{
    /**
     * Get the body to answer the delivery with.
     *
     * @return array<string, mixed>|Response
     */
    public function reply(Request $request): array|Response;
}
