<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super Admin API: /api/super-admin/v1
|--------------------------------------------------------------------------
|
| The super admin panel. Each area adds one file here and requires it inside
| this group. Controllers live in App\Http\Controllers\Api\SuperAdmin\V1\<Area>.
| Every route needs a token; the super admin checks replace this in Admin.
|
*/

Route::prefix('super-admin/v1')->as('super-admin.')->middleware('auth:api')->group(function (): void {
    //
});
