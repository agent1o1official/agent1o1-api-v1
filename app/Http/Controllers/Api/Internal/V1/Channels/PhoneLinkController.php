<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Channels\PhoneLinkRefused;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\PhoneLinks;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Link the member's own mobile number, so they can text the workspace's number: ask for a code, then confirm it. */
final class PhoneLinkController extends Controller
{
    public function __construct(private readonly PhoneLinks $links) {}

    /**
     * Text a code.
     *
     * @throws PhoneLinkRefused
     */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        $request->validate(['phone' => ['required', 'string', 'max:32']]);
        $this->links->start($workspace, $user, $request->string('phone')->toString());

        return ApiResponse::success([], 'We texted you a code.');
    }

    /**
     * Confirm the code.
     *
     * @throws PhoneLinkRefused
     */
    public function update(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $identity = $this->links->confirm($workspace, $user, $request->string('code')->toString());

        return ApiResponse::success(['identity' => ['id' => $identity->id, 'kind' => $identity->account->kind->value, 'account' => $identity->account->name, 'linked_at' => $identity->linked_at]], 'Your number is linked. You can text it now.');
    }
}
