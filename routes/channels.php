<?php

declare(strict_types=1);

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->id === $id);

Broadcast::channel('workspaces.{workspace}.runs', fn (User $user, string $workspace): bool => Workspace::query()->find($workspace)?->roleOf($user)?->has(Permission::RunView) ?? false);

Broadcast::channel('workspaces.{workspace}.runs.{run}', fn (User $user, string $workspace, string $run): bool => (Workspace::query()->find($workspace)?->roleOf($user)?->has(Permission::RunView) ?? false) && Run::query()->whereKey($run)->where('workspace_id', $workspace)->exists());
