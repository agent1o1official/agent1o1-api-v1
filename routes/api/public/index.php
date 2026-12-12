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
| Every route needs a token; workspace API keys replace this in Auth.
|
*/

Route::prefix('public/v1')->as('public.')->middleware('auth:api')->group(function (): void {
    //
});
