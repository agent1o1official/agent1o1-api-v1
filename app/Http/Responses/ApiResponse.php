<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use LogicException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Build every JSON answer of the API in one envelope.
 *
 * The shape (success, statusCode, message, data) is the one agent1o1-api's clients already read.
 */
final class ApiResponse
{
    /** Answer with data. */
    public static function success(mixed $data = null, string $message = 'Success', int $status = HttpResponse::HTTP_OK): JsonResponse
    {
        return response()->json([
            'success' => true,
            'statusCode' => $status,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /** Answer that something was created. */
    public static function created(mixed $data = null, string $message = 'Created'): JsonResponse
    {
        return self::success($data, $message, HttpResponse::HTTP_CREATED);
    }

    /**
     * Answer with one page of a resource collection, with meta beside data.
     *
     * @throws LogicException
     */
    public static function paginated(AnonymousResourceCollection $resource, string $message = 'Success'): JsonResponse
    {
        $paginator = $resource->resource;

        if (! $paginator instanceof LengthAwarePaginator) {
            throw new LogicException('ApiResponse::paginated() needs a paginated resource collection.');
        }

        return response()->json([
            'success' => true,
            'statusCode' => HttpResponse::HTTP_OK,
            'message' => $message,
            'data' => $resource->collection,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Answer with one cursor page of a resource collection, for lists that can't be counted.
     *
     * @throws LogicException
     */
    public static function cursorPaginated(AnonymousResourceCollection $resource, string $message = 'Success'): JsonResponse
    {
        $paginator = $resource->resource;

        if (! $paginator instanceof CursorPaginator) {
            throw new LogicException('ApiResponse::cursorPaginated() needs a cursor-paginated resource collection.');
        }

        return response()->json([
            'success' => true,
            'statusCode' => HttpResponse::HTTP_OK,
            'message' => $message,
            'data' => $resource->collection,
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /** Answer with an empty body. */
    public static function noContent(): Response
    {
        return response()->noContent();
    }

    /** Answer with an error. */
    public static function error(string $message = 'Something went wrong', int $status = HttpResponse::HTTP_BAD_REQUEST, mixed $errors = null): JsonResponse
    {
        $payload = [
            'success' => false,
            'statusCode' => $status,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    /** Answer that the input was invalid. */
    public static function validationError(mixed $errors, string $message = 'The given data was invalid'): JsonResponse
    {
        return self::error($message, HttpResponse::HTTP_UNPROCESSABLE_ENTITY, $errors);
    }

    /** Answer that the caller is not signed in. */
    public static function unauthorized(string $message = 'Unauthenticated'): JsonResponse
    {
        return self::error($message, HttpResponse::HTTP_UNAUTHORIZED);
    }

    /** Answer that the caller may not do this. */
    public static function forbidden(string $message = 'This action is unauthorized'): JsonResponse
    {
        return self::error($message, HttpResponse::HTTP_FORBIDDEN);
    }

    /** Answer that nothing was found. */
    public static function notFound(string $message = 'Resource not found'): JsonResponse
    {
        return self::error($message, HttpResponse::HTTP_NOT_FOUND);
    }

    /** Answer that the caller is sending too many requests. */
    public static function tooManyRequests(string $message = 'Too many requests'): JsonResponse
    {
        return self::error($message, HttpResponse::HTTP_TOO_MANY_REQUESTS);
    }

    /** Answer that the server failed. */
    public static function serverError(string $message = 'Server error'): JsonResponse
    {
        return self::error($message, HttpResponse::HTTP_INTERNAL_SERVER_ERROR);
    }
}
