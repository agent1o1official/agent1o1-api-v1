<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\Slack\SlackAppManifest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Give the manifest for a member's own Slack app: the one to create it from, or with an account, the one that finishes it. */
final class SlackManifestController extends Controller
{
    /** Show it. */
    public function show(Request $request, Workspace $workspace, SlackAppManifest $manifests): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        $request->validate(['name' => ['nullable', 'string', 'max:255'], 'account' => ['nullable', 'uuid']]);

        $account = null;

        if ($request->filled('account')) {
            $account = ChannelAccount::query()->where('workspace_id', $workspace->id)->where('kind', ChannelKind::Slack)->findOrFail($request->string('account')->toString());
            abort_if(($account->settings['platform'] ?? false) === true, 404, 'This account uses the platform Slack app, which needs no manifest.');
        }

        $name = $request->filled('name') ? $request->string('name')->toString() : ($account->name ?? '');

        return ApiResponse::success(['manifest' => $manifests->for($name, $account), 'complete' => $account instanceof ChannelAccount]);
    }
}
