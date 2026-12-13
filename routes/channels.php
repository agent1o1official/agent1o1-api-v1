<?php

declare(strict_types=1);

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Channels\Device;
use App\Models\Pages\Page;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentHost;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->id === $id);

Broadcast::channel('workspaces.{workspace}.runs', fn (User $user, string $workspace): bool => Workspace::query()->find($workspace)?->roleOf($user)?->has(Permission::RunView) ?? false);

Broadcast::channel('workspaces.{workspace}.runs.{run}', fn (User $user, string $workspace, string $run): bool => (Workspace::query()->find($workspace)?->roleOf($user)?->has(Permission::RunView) ?? false) && Run::query()->whereKey($run)->where('workspace_id', $workspace)->exists());

Broadcast::channel('workspaces.{workspace}.workflow-builder-sessions.{session}', fn (User $user, string $workspace, string $session): bool => (Workspace::query()->find($workspace)?->roleOf($user)?->has(Permission::WorkflowBuilderUse) ?? false) && WorkflowBuilderSession::query()->whereKey($session)->where('workspace_id', $workspace)->exists());

Broadcast::channel('device.{device}', fn (User $user, string $device): bool => Device::query()->whereKey($device)->where('user_id', $user->id)->exists());

Broadcast::channel('orb.{user}', fn (User $user, string $id): bool => $user->id === $id);

Broadcast::channel('agent-sessions.{session}', fn (User $user, string $session): bool => ($found = Session::query()->with('workspace')->find($session)) instanceof Session && $found->host === AgentHost::KEY && resolve(SessionHosts::class)->for($found)->canAccess($user, $found));

Broadcast::channel('workspaces.{workspace}.pages.{page}', fn (User $user, string $workspace, string $page): bool => (Workspace::query()->find($workspace)?->roleOf($user)?->has(Permission::PageView) ?? false) && Page::query()->whereKey($page)->where('workspace_id', $workspace)->exists());
