<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Models\Notifications\Announcement;
use App\Services\Integrations\Nodes\Cast;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Refuse member writes while a published maintenance notice that blocks writes is open; reads, sign-in, webhooks and the admin panel still work. */
final readonly class BlockWritesDuringMaintenance
{
    private const array READ_ONLY_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), self::READ_ONLY_METHODS, true) || $request->is(...config()->array('broadcasts.maintenance.allow', []))) {
            return $next($request);
        }

        $window = $this->openWindow();

        if (! $window instanceof Announcement) {
            return $next($request);
        }

        $until = $window->ends_at?->toIso8601String();
        $response = ApiResponse::error($window->read_only_message ?? "{$window->title}: the app is read-only for maintenance".($until !== null ? " until {$until}" : '').'. Try again shortly.', Response::HTTP_SERVICE_UNAVAILABLE, ['reason' => 'maintenance']);

        if ($window->ends_at !== null) {
            $response->headers->set('Retry-After', (string) max(1, (int) now()->diffInSeconds($window->ends_at, false)));
        }

        return $response;
    }

    /** Get the open window, checked at most every few seconds; a database problem never blocks requests. */
    private function openWindow(): ?Announcement
    {
        try {
            $id = Cache::remember('maintenance.blocking_window', 10, fn (): string => Cast::string(Announcement::query()->where('type', 'maintenance')->where('blocks_writes', true)->whereNotNull('published_at')
                ->where('starts_at', '<=', now())->where('ends_at', '>', now())->value('id') ?? ''));

            return $id === '' ? null : Announcement::query()->find($id);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
