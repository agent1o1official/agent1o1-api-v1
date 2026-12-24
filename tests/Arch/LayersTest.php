<?php

declare(strict_types=1);

use App\Actions\Orb\ReceiveMessage;
use App\Http\Controllers\Api\Internal\V1\Runtime\SessionController;
use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Providers\AppServiceProvider;
use App\Services\Runtime\Loop\TurnLoop;

/*
|--------------------------------------------------------------------------
| Areas and layers (PLAN.md, section 3)
|--------------------------------------------------------------------------
|
| Products use Engines, Engines use Shared, Shared uses Platform. Nothing
| lower uses something higher, and nothing but Admin uses Admin. An area's
| code is every App\<Folder>\<Area> namespace, so the rule holds in every folder.
|
| Pest's toUse() checks one namespace pair at a time, which takes seconds for
| twenty areas in twenty folders, so this test reads the code itself instead.
|
*/

const AREA_LAYERS = [
    'Auth' => 0, 'Workspaces' => 0, 'Billing' => 0, 'Notifications' => 0,
    'Integrations' => 1, 'Channels' => 1, 'Ai' => 1, 'Knowledge' => 1, 'Skills' => 1,
    'Triggers' => 1, 'Runs' => 1, 'Approvals' => 1, 'Artifacts' => 1,
    'Runtime' => 2, 'Workflows' => 2,
    'Orb' => 3, 'Agents' => 3, 'Pages' => 3, 'Templates' => 3,
    'Admin' => 4,
];

const AREA_FOLDERS = [
    'Actions', 'Ai\Agents', 'Ai\Tools', 'Console\Commands', 'Contracts', 'Data', 'Enums', 'Events',
    'Exceptions', 'Http\Requests', 'Http\Resources', 'Jobs', 'Listeners', 'Mail', 'Mcp\Tools',
    'Models', 'Notifications', 'Policies', 'Services',
    'Http\Controllers\Api\Internal\V1', 'Http\Controllers\Api\Public\V1',
];

/** Get the area a class belongs to, or null when it is in none. */
function areaOf(string $class): ?string
{
    if (str_starts_with($class, 'App\Http\Controllers\Api\SuperAdmin\\')) {
        return 'Admin';
    }

    foreach (AREA_FOLDERS as $folder) {
        $prefix = "App\\{$folder}\\";

        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $area = strstr(substr($class, strlen($prefix)), '\\', true);

        if ($area !== false && array_key_exists($area, AREA_LAYERS)) {
            return $area;
        }
    }

    return null;
}

/**
 * Get the names a class uses from a higher layer, or from Admin.
 *
 * @param  list<string>  $uses
 *
 * @return list<string>
 */
function layerViolations(string $class, array $uses): array
{
    $area = areaOf($class);

    if ($area === null) {
        return [];
    }

    return array_values(array_filter($uses, function (string $use) use ($area): bool {
        $usedArea = areaOf($use);

        return $usedArea !== null && AREA_LAYERS[$usedArea] > AREA_LAYERS[$area];
    }));
}

it('finds the area in every folder', function (string $class, ?string $area): void {
    expect(areaOf($class))->toBe($area);
})->with([
    [ReceiveMessage::class, 'Orb'],
    ['App\Ai\Agents\Orb\OrbAgent', 'Orb'],
    ['App\Models\Notifications\InboxItem', 'Notifications'],
    ['App\Notifications\Billing\InvoicePaid', 'Billing'],
    [SessionController::class, 'Runtime'],
    ['App\Http\Controllers\Api\SuperAdmin\V1\Customers\CustomerController', 'Admin'],
    [AppServiceProvider::class, null],
    ['App\Models\Auth', null],
]);

it('flags a lower layer that uses a higher one', function (): void {
    expect(layerViolations(TurnLoop::class, [Thread::class, User::class]))
        ->toBe([Thread::class])
        ->and(layerViolations('App\Actions\Billing\ChargeCredits', ['App\Services\Admin\Alerts\RaiseAlert']))
        ->toBe(['App\Services\Admin\Alerts\RaiseAlert'])
        ->and(layerViolations(ReceiveMessage::class, [TurnLoop::class]))
        ->toBe([]);
});

it('keeps every area to its own layer or a lower one', function (): void {
    $violations = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app', FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $code = (string) file_get_contents($file->getPathname());

        if (preg_match('/^namespace\s+([^;]+);/m', $code, $namespace) !== 1) {
            continue;
        }

        $class = $namespace[1].'\\'.$file->getBasename('.php');

        preg_match_all('/\\\\?\b(App\\\\[A-Za-z0-9_\\\\]+)/', $code, $uses);

        foreach (layerViolations($class, array_values(array_unique($uses[1]))) as $use) {
            $violations[] = "{$class} uses {$use}";
        }
    }

    expect($violations)->toBe([]);
});
