<?php

declare(strict_types=1);

namespace App\Services\Ai\Calls;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Who and what the AI calls being made now are for, so each one is logged against them.
 *
 * Calls nest: an inner scope adds to the outer one and restores it when done.
 * The trace id is shared with logs and jobs through Laravel's context.
 */
#[Scoped]
final class AiCallContext
{
    public const string TRACE_KEY = 'trace_id';

    /** @var array<string, string> */
    private array $attributes = [];

    /**
     * Run a callback with more attributes in scope.
     *
     * @template TResult
     *
     * @param  array<string, ?string>  $attributes
     * @param  callable(): TResult  $callback
     *
     * @return TResult
     */
    public function run(array $attributes, callable $callback): mixed
    {
        $previous = $this->attributes;
        $this->attributes = [...$previous, ...array_filter($attributes, fn (?string $value): bool => $value !== null && $value !== '')];
        $this->traceId();

        try {
            return $callback();
        } finally {
            $this->attributes = $previous;
        }
    }

    /** Get an attribute in scope. */
    public function get(string $key): ?string
    {
        return $this->attributes[$key] ?? null;
    }

    /** Get the trace id, starting one when there is none. */
    public function traceId(): string
    {
        $traceId = Context::get(self::TRACE_KEY);

        if (is_string($traceId) && $traceId !== '') {
            return $traceId;
        }

        $traceId = (string) Str::uuid();
        Context::add(self::TRACE_KEY, $traceId);

        return $traceId;
    }
}
