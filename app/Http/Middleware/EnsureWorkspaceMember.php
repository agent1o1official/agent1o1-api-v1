<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Let only members into a workspace's routes, and nobody into a suspended workspace. */
final class EnsureWorkspaceMember
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->route('workspace');
        $user = $request->user();

        abort_unless($workspace instanceof Workspace && $user instanceof User, 404);
        abort_if($workspace->isSuspended(), 403, 'This workspace has been suspended.');
        abort_if($workspace->roleOf($user) === null, 403, 'You are not a member of this workspace.');

        return $next($request);
    }
}
