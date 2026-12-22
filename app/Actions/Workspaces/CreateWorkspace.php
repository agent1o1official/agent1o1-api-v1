<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Create a workspace and make its creator the owner. */
final readonly class CreateWorkspace
{
    /** Create the workspace, add the owner as a member, and switch them into it. */
    public function handle(User $owner, string $name, string $timezone = 'UTC'): Workspace
    {
        $create = fn (): Workspace => DB::transaction(function () use ($owner, $name, $timezone): Workspace {
            $workspace = Workspace::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'timezone' => $timezone,
                'owner_id' => $owner->id,
            ]);

            $workspace->members()->create(['user_id' => $owner->id, 'role' => Role::Owner, 'joined_at' => now()]);

            $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

            return $workspace;
        });

        // Someone else can take the slug between the check and the insert, so choose again.
        return retry(3, $create, 0, fn (Throwable $exception): bool => $exception instanceof UniqueConstraintViolationException);
    }

    /** Make a slug from the name that no workspace, even a deleted one, has used. */
    private function uniqueSlug(string $name): string
    {
        // Leave room in the column for the suffix; a slug can be longer than the name it came from.
        $base = rtrim(substr(Str::slug($name), 0, 200), '-') ?: 'workspace';
        $slug = $base;

        for ($suffix = 1; Workspace::withTrashed()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
