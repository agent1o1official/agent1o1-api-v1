<?php

declare(strict_types=1);

use App\Enums\Workspaces\Permission;
use App\Events\Notifications\AnnouncementsChanged;
use App\Models\Auth\User;
use App\Models\Channels\Device;
use App\Models\Pages\Page;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentHost;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Workspace Access
|--------------------------------------------------------------------------
|
| Workspace channels refuse a suspended workspace, as its API routes do.
|
*/

$allowed = fn (User $user, string $workspace, Permission $permission): bool => ($found = Workspace::query()->find($workspace)) instanceof Workspace && ! $found->isSuspended() && $found->allows($user, $permission);

/*
|--------------------------------------------------------------------------
| User Channel
|--------------------------------------------------------------------------
|
| A member's private channel. User ids are UUIDs, so they are compared as
| strings.
|
*/

Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->id === $id);

/*
|--------------------------------------------------------------------------
| Announcements Channel
|--------------------------------------------------------------------------
|
| Nudges every signed-in member to fetch their announcements again. It
| carries nothing, so anyone signed in may listen.
|
*/

Broadcast::channel(AnnouncementsChanged::CHANNEL, fn (User $user): bool => true);

/*
|--------------------------------------------------------------------------
| Workspace Runs Channel
|--------------------------------------------------------------------------
|
| Run updates across a workspace, for members who can view runs.
|
*/

Broadcast::channel('workspaces.{workspace}.runs', fn (User $user, string $workspace): bool => $allowed($user, $workspace, Permission::RunView));

/*
|--------------------------------------------------------------------------
| Run Channel
|--------------------------------------------------------------------------
|
| One run's updates, for members who can view runs in that run's
| workspace.
|
*/

Broadcast::channel('workspaces.{workspace}.runs.{run}', fn (User $user, string $workspace, string $run): bool => $allowed($user, $workspace, Permission::RunView) && Run::query()->whereKey($run)->where('workspace_id', $workspace)->exists());

/*
|--------------------------------------------------------------------------
| Workflow Builder Channel
|--------------------------------------------------------------------------
|
| A workflow builder session's streamed replies, for members who can use
| the builder in its workspace.
|
*/

Broadcast::channel('workspaces.{workspace}.workflow-builder-sessions.{session}', fn (User $user, string $workspace, string $session): bool => $allowed($user, $workspace, Permission::WorkflowBuilderUse) && WorkflowBuilderSession::query()->whereKey($session)->where('workspace_id', $workspace)->exists());

/*
|--------------------------------------------------------------------------
| Workflow Presence Channel
|--------------------------------------------------------------------------
|
| Who has a workflow open, for members who can view workflows in its
| workspace; each member joins as their id, name and avatar.
|
*/

Broadcast::channel('workspaces.{workspace}.workflows.{workflow}', fn (User $user, string $workspace, string $workflow): array|false => $allowed($user, $workspace, Permission::WorkflowView) && Workflow::query()->whereKey($workflow)->where('workspace_id', $workspace)->exists()
    ? ['id' => $user->id, 'name' => $user->name, 'avatar' => $user->avatarUrl()]
    : false);

/*
|--------------------------------------------------------------------------
| Device Channel
|--------------------------------------------------------------------------
|
| Pushes to one of the member's own devices.
|
*/

Broadcast::channel('device.{device}', fn (User $user, string $device): bool => Device::query()->whereKey($device)->where('user_id', $user->id)->exists());

/*
|--------------------------------------------------------------------------
| Orb Channel
|--------------------------------------------------------------------------
|
| A member's own Orb, which only they can listen to.
|
*/

Broadcast::channel('orb.{userId}', fn (User $user, string $userId): bool => $user->id === $userId);

/*
|--------------------------------------------------------------------------
| Agent Session Channel
|--------------------------------------------------------------------------
|
| An agent conversation's streamed turns, for whoever the session's host
| lets in.
|
*/

Broadcast::channel('agent-sessions.{session}', fn (User $user, string $session): bool => ($found = Session::query()->with('workspace')->find($session)) instanceof Session && ($workspace = $found->getRelationValue('workspace')) instanceof Workspace && ! $workspace->isSuspended() && $found->host === AgentHost::KEY && resolve(SessionHosts::class)->for($found)->canAccess($user, $found));

/*
|--------------------------------------------------------------------------
| Page Channel
|--------------------------------------------------------------------------
|
| Live updates to a page, for members who can view pages in its workspace.
|
*/

Broadcast::channel('workspaces.{workspace}.pages.{page}', fn (User $user, string $workspace, string $page): bool => $allowed($user, $workspace, Permission::PageView) && Page::query()->whereKey($page)->where('workspace_id', $workspace)->exists());
