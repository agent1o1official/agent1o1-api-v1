<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\BlockWritesDuringMaintenance;
use App\Http\Middleware\EnsurePublicApiEnabled;
use App\Http\Middleware\EnsureWorkspaceMember;
use App\Http\Middleware\RejectInvalidToken;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ShareRequestContext;
use App\Http\Middleware\SuperAdmin\AuditSuperAdminRequest;
use App\Http\Middleware\SuperAdmin\EnsureSuperAdminAbility;
use App\Http\Middleware\SuperAdmin\EnsureSuperAdminIpAllowed;
use App\Http\Middleware\SuperAdmin\EnsureSuperAdminIsActive;
use App\Http\Middleware\SuperAdmin\EnsureSuperAdminTwoFactor;
use App\Http\Middleware\SuperAdmin\IdempotentSuperAdminRequest;
use App\Http\Middleware\TouchAccessTokenUsage;
use App\Http\Middleware\TreatRequestAsHttps;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: [
            __DIR__.'/../routes/api/internal/index.php',
            __DIR__.'/../routes/api/public/index.php',
            __DIR__.'/../routes/api/super_admin/index.php',
            __DIR__.'/../routes/webhooks.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        attributes: ['prefix' => 'api', 'middleware' => ['auth:api']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'workspace.member' => EnsureWorkspaceMember::class,
            'public-api.enabled' => EnsurePublicApiEnabled::class,
            'api-key' => AuthenticateApiKey::class,
            'auth.optional' => RejectInvalidToken::class,
            'super-admin.ip' => EnsureSuperAdminIpAllowed::class,
            'super-admin.active' => EnsureSuperAdminIsActive::class,
            'super-admin.two-factor' => EnsureSuperAdminTwoFactor::class,
            'super-admin.can' => EnsureSuperAdminAbility::class,
            'super-admin.audit' => AuditSuperAdminRequest::class,
            'super-admin.idempotent' => IdempotentSuperAdminRequest::class,
        ]);

        // Spaces and line breaks in a step's settings mean something, such as a separator to split on.
        $middleware->trimStrings(except: [fn (Request $request): bool => $request->is('api/v1/workspaces/*/workflows/*/graph', 'api/v1/workspaces/*/workflows/*/nodes/*/test', 'api/v1/workspaces/*/workflow-builder-sessions/*/draft')]);
        $middleware->prepend(TreatRequestAsHttps::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->api(append: [ShareRequestContext::class, TouchAccessTokenUsage::class, BlockWritesDuringMaintenance::class]);

        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AuthenticateApiKey::class);
        $middleware->prependToPriorityList(before: AuthenticateApiKey::class, prepend: EnsurePublicApiEnabled::class);

        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->dontReportWhen(fn (Throwable $e): bool => $e instanceof ApiException && $e->status() < 500);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') || $e instanceof HttpResponseException) {
                return null;
            }

            return match (true) {
                $e instanceof ApiException => ApiResponse::error($e->getMessage(), $e->status(), $e->errors())->withHeaders($e->headers()),
                $e instanceof ValidationException => ApiResponse::validationError($e->errors(), $e->getMessage()),
                $e instanceof AuthenticationException => ApiResponse::unauthorized($e->getMessage()),
                $e instanceof NotFoundHttpException => ApiResponse::notFound($e->getPrevious() instanceof ModelNotFoundException ? 'Resource not found' : 'Endpoint not found'),
                $e instanceof HttpExceptionInterface => ApiResponse::error($e->getMessage() ?: 'Something went wrong', $e->getStatusCode())->withHeaders($e->getHeaders()),
                default => ApiResponse::serverError(config()->boolean('app.debug') ? $e->getMessage() : 'Server error'),
            };
        });
    })->create();
