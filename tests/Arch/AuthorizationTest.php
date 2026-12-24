<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Approvals\ApprovalDecisionBatchController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelAvailabilityController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelInterestController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\LeaveWorkspaceController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\WorkspaceController;
use App\Http\Middleware\EnsureWorkspaceMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class);

/*
|--------------------------------------------------------------------------
| Who can do what
|--------------------------------------------------------------------------
|
| `workspace.member` lets every member in, viewers included, so each action
| behind it must also check what the member's role allows, or what they own.
| An action that forgets would let a viewer change anything; this test
| fails until it checks something, or is listed below with its reason.
|
*/

/**
 * Actions every member may take, so being a member is the whole check.
 *
 * Deciding approvals in a batch is listed because `ResolveApprovals` checks `canBeDecidedBy()` on each one and skips the rest.
 *
 * @return list<string>
 */
function memberOnlyActions(): array
{
    return [
        ApprovalDecisionBatchController::class.'@store',
        ChannelAvailabilityController::class.'@index',
        ChannelInterestController::class.'@store',
        NotificationPreferenceController::class.'@show',
        NotificationPreferenceController::class.'@update',
        LeaveWorkspaceController::class.'@store',
    ];
}

/** Determine whether the code checks a permission, a role or who owns something. */
function checksAccess(string $code): bool
{
    return preg_match('/Gate::(authorize|allows|denies|check|any|none)\(|->authorize\w*\(|->allows\(|->can\(|->cannot\(|->roleOf\(|->canAccess\(|->canBeDecidedBy\(/', $code) === 1;
}

/** Get the source code of a method. */
function methodCode(ReflectionMethod $method): string
{
    $lines = file((string) $method->getFileName()) ?: [];

    return implode('', array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));
}

/** Determine whether a controller method checks access itself, through its own helpers, or through its form request. */
function actionChecksAccess(ReflectionMethod $method, int $depth = 0): bool
{
    $code = methodCode($method);

    if (checksAccess($code)) {
        return true;
    }

    foreach ($method->getParameters() as $parameter) {
        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class) && method_exists($type->getName(), 'authorize') && checksAccess(methodCode(new ReflectionMethod($type->getName(), 'authorize')))) {
            return true;
        }
    }

    if ($depth >= 3) {
        return false;
    }

    preg_match_all('/\$this->(\w+)\(/', $code, $calls);
    $class = $method->getDeclaringClass();

    return array_any(array_unique($calls[1]), fn (string $call): bool => $class->hasMethod($call) && actionChecksAccess($class->getMethod($call), $depth + 1));
}

it('tells an action that checks access from one that does not', function (): void {
    expect(checksAccess("Gate::authorize('perform', [\$workspace, Permission::TriggerManage]);"))->toBeTrue()
        ->and(checksAccess('$workspace->allows($user, Permission::AgentManage)'))->toBeTrue()
        ->and(checksAccess('$this->authorizePage($workspace, $page);'))->toBeTrue()
        ->and(checksAccess('return ApiResponse::success($workspace);'))->toBeFalse()
        ->and(actionChecksAccess(new ReflectionMethod(TriggerController::class, 'update')))->toBeTrue()
        ->and(actionChecksAccess(new ReflectionMethod(WorkspaceController::class, 'update')))->toBeTrue()
        ->and(actionChecksAccess(new ReflectionMethod(ChannelAvailabilityController::class, 'index')))->toBeFalse();
});

it('checks what the member may do in every action behind workspace.member', function (): void {
    $unchecked = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();

        if (! in_array('workspace.member', $middleware, true) && ! in_array(EnsureWorkspaceMember::class, $middleware, true)) {
            continue;
        }

        $action = $route->getActionName();

        if ($action === 'Closure') {
            $unchecked[] = "{$route->uri()} is a closure: give it a controller that checks access";

            continue;
        }

        [$controller, $method] = str_contains($action, '@') ? explode('@', $action, 2) : [$action, '__invoke'];

        if (in_array("{$controller}@{$method}", memberOnlyActions(), true) || actionChecksAccess(new ReflectionMethod($controller, $method))) {
            continue;
        }

        $unchecked[] = "{$controller}@{$method} ({$route->uri()})";
    }

    expect(array_values(array_unique($unchecked)))->toBe([]);
});

it('lists only member-only actions that still exist', function (): void {
    foreach (memberOnlyActions() as $action) {
        [$controller, $method] = explode('@', $action, 2);

        expect(method_exists($controller, $method))->toBeTrue("{$action} no longer exists: remove it from the list");
    }
});
