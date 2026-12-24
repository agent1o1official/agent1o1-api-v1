<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API: /api/public/v1
|--------------------------------------------------------------------------
|
| The developer API. Each area adds one file here and requires it inside
| this group. Controllers live in App\Http\Controllers\Api\Public\V1\<Area>.
| Every route needs a workspace API key, and the public API switched on.
|
| Held back until the public API launches: uncomment the lines below to
| open it. PublicApiTest registers the same files, so they stay tested.
|
*/

Route::prefix('public/v1')->as('public.')->middleware(['public-api.enabled', 'api-key', 'throttle:public-api'])->group(function (): void {
    require __DIR__.'/auth.php';
    // require __DIR__.'/workflows.php';
    // require __DIR__.'/runs.php';
    // require __DIR__.'/agents.php';
    // require __DIR__.'/integrations.php';
});
