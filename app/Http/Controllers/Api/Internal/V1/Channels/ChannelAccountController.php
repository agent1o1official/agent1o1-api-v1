<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Actions\Channels\ConnectChannelAccount;
use App\Actions\Channels\DisconnectChannelAccount;
use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\StoreChannelAccountRequest;
use App\Http\Requests\Channels\UpdateChannelAccountRequest;
use App\Http\Resources\Channels\ChannelAccountResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, connect, show, change and disconnect the workspace's channel accounts. */
final class ChannelAccountController extends Controller
{
    /** List them. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);

        return ApiResponse::success(['accounts' => ChannelAccountResource::collection(ChannelAccount::query()->whereBelongsTo($workspace)->withCount('conversations')->orderBy('kind')->orderBy('name')->get())]);
    }

    /** Connect one. */
    public function store(StoreChannelAccountRequest $request, Workspace $workspace, #[CurrentUser] User $user, ConnectChannelAccount $connect, ChannelManager $channels): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);

        /** @var array<string, mixed> $credentials */
        $credentials = $request->array('credentials');

        $account = $connect->handle(
            $workspace,
            $user,
            ChannelKind::from($request->string('kind')->toString()),
            $request->string('name')->toString(),
            $credentials,
            $request->filled('destination') ? $request->string('destination')->toString() : null,
            $request->filled('destination_id') ? $request->string('destination_id')->toString() : null,
        );

        return ApiResponse::created([
            'account' => ChannelAccountResource::make($account),
            'setup' => $channels->for($account->kind)->capabilities()->manualWebhook ? ['webhook_url' => route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]), 'verify_token' => $account->webhook_secret] : null,
        ], 'Account connected.');
    }

    /** Show one. */
    public function show(Workspace $workspace, ChannelAccount $account): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        abort_if($account->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['account' => ChannelAccountResource::make($account->loadCount('conversations'))]);
    }

    /** Rename, pause or re-point one. */
    public function update(UpdateChannelAccountRequest $request, Workspace $workspace, ChannelAccount $account, RecordAuditEvent $audit): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if($account->workspace_id !== $workspace->id, 404);

        $credentials = $request->credentialChanges($account);
        $account->update([...$request->accountChanges(), ...($credentials === null ? [] : ['credentials' => $credentials])]);
        $audit->handle($workspace, AuditAction::ChannelAccountUpdated, $account, ['changed' => array_keys($account->getChanges())]);

        return ApiResponse::success(['account' => ChannelAccountResource::make($account)], 'Account updated.');
    }

    /** Disconnect one. */
    public function destroy(Workspace $workspace, ChannelAccount $account, DisconnectChannelAccount $disconnect): Response
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if($account->workspace_id !== $workspace->id, 404);

        $disconnect->handle($account);

        return ApiResponse::noContent();
    }
}
