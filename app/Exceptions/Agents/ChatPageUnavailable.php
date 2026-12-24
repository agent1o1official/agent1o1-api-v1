<?php

declare(strict_types=1);

namespace App\Exceptions\Agents;

use App\Exceptions\ApiException;

/** Thrown when a visitor's message can't be answered now: the last one is still being answered, or the assistant can't answer at all. */
final class ChatPageUnavailable extends ApiException
{
    /**
     * Create a new exception.
     */
    private function __construct(string $message, private readonly int $httpStatus)
    {
        parent::__construct($message);
    }

    /** The last message is still being answered. */
    public static function busy(): self
    {
        return new self('Still answering your last message.', 409);
    }

    /** The workspace can't run the assistant right now. */
    public static function unavailable(): self
    {
        return new self('This assistant can\'t answer right now.', 503);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->httpStatus;
    }
}
