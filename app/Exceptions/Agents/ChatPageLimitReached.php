<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when a visitor's conversation, its files or the page itself has had its share for now. */
final class ChatPageLimitReached extends ApiException
{
    /** The conversation is full. */
    public static function conversation(): self
    {
        return new self('This chat has reached its limit. Start a new one to carry on.');
    }

    /** The conversation holds as many files as it may. */
    public static function files(): self
    {
        return new self('This chat can\'t take any more files.');
    }

    /** The page answered all it may today. */
    public static function page(): self
    {
        return new self('This assistant has answered all it can today. Please come back tomorrow.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 429;
    }
}
