<?php

declare(strict_types=1);

namespace App\Exceptions\Pages;

use App\Exceptions\ApiException;

/** Thrown when a page has started as many runs today as its owner allows. */
final class PageLimitReached extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 429;
    }
}
