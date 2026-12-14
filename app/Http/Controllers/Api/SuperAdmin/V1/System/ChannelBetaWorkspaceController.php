<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Enums\Channels\ChannelKind;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelBetaWorkspace;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\System\ChannelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, add and remove the workspaces in a channel's beta. */
final readonly class ChannelBetaWorkspaceController
{
    public function __construct(private ChannelSettings $settings) {}

    /** List them. */
    public function index(string $channel): JsonResponse
    {
        $ids = ChannelBetaWorkspace::query()->where('kind', ChannelKind::from($channel)->value)->pluck('workspace_id')->all();

        return ApiResponse::success(Workspace::query()->whereIn('id', $ids)->get(['id', 'name', 'slug'])->toArray());
    }

    /** Add one. */
    public function store(AdminRequest $request, string $channel): JsonResponse
    {
        $request->validate(['workspace_id' => ['required', 'uuid', 'exists:workspaces,id']]);
        $this->settings->addBeta($request->admin(), ChannelKind::from($channel), $request->string('workspace_id')->toString());

        return ApiResponse::created(null, 'Workspace added to the beta.');
    }

    /** Remove one. */
    public function destroy(AdminRequest $request, string $channel, string $workspace): Response
    {
        $this->settings->removeBeta($request->admin(), ChannelKind::from($channel), $workspace);

        return ApiResponse::noContent();
    }
}
