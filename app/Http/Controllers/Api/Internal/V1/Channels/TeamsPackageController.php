<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\Teams\TeamsAppPackage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/** Download the Teams app package an admin uploads to Teams to add the bot. */
final class TeamsPackageController extends Controller
{
    /** Download it. */
    public function show(Workspace $workspace, TeamsAppPackage $package): Response
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        abort_if(blank(config('channels.teams.app_id')), 404, 'Teams is not set up on this server.');

        return response($package->zip(), 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="teams-app.zip"']);
    }
}
