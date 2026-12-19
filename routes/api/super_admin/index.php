<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super Admin API: /api/super-admin/v1
|--------------------------------------------------------------------------
|
| Behind one switch, SUPER_ADMIN_ENABLED: with it off nothing is registered.
| The IP allowlist runs before anything else, sign-in included. Each area
| adds one file here; controllers live in
| App\Http\Controllers\Api\SuperAdmin\V1\<Area>.
|
*/

if (! config()->boolean('super_admin.enabled')) {
    return;
}

$authenticated = ['throttle:super-admin', 'auth:super-admin', 'super-admin.ip:account', 'super-admin.active'];
$full = [...$authenticated, 'super-admin.two-factor', 'super-admin.audit'];

$group = Route::prefix(config()->string('super_admin.prefix'))->as('super-admin.')->middleware('super-admin.ip');

if (filled(config('super_admin.host'))) {
    $group->domain(config()->string('super_admin.host'));
}

$group->group(function () use ($authenticated, $full): void {
    require __DIR__.'/auth.php';
    require __DIR__.'/accounts.php';
    require __DIR__.'/customers.php';
    require __DIR__.'/billing.php';
    require __DIR__.'/pricing.php';
    require __DIR__.'/revenue.php';
    require __DIR__.'/models.php';
    require __DIR__.'/catalog.php';
    require __DIR__.'/system.php';
    require __DIR__.'/alerts.php';
    require __DIR__.'/operations.php';
    require __DIR__.'/growth.php';
    require __DIR__.'/intelligence.php';
});
