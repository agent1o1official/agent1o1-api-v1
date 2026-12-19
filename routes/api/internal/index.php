<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Internal API: /api/v1
|--------------------------------------------------------------------------
|
| Our own web, mobile and desktop apps. Each area adds one file here
| (routes/api/internal/<area>.php) and requires it inside this group.
| Controllers live in App\Http\Controllers\Api\Internal\V1\<Area>.
|
*/

Route::prefix('v1')->as('internal.')->group(function (): void {
    require __DIR__.'/auth.php';
    require __DIR__.'/workspaces.php';
    require __DIR__.'/billing.php';
    require __DIR__.'/notifications.php';
    require __DIR__.'/integrations.php';
    require __DIR__.'/nodes.php';
    require __DIR__.'/ai.php';
    require __DIR__.'/knowledge.php';
    require __DIR__.'/skills.php';
    require __DIR__.'/runs.php';
    require __DIR__.'/approvals.php';
    require __DIR__.'/triggers.php';
    require __DIR__.'/channels.php';
    require __DIR__.'/artifacts.php';
    require __DIR__.'/orb.php';
    require __DIR__.'/runtime.php';
    require __DIR__.'/workflows.php';
    require __DIR__.'/agents.php';
    require __DIR__.'/pages.php';
    require __DIR__.'/templates.php';
});
