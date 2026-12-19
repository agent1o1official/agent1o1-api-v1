<?php

declare(strict_types=1);

namespace Database\Factories\Workspaces;

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'owner_id' => User::factory(),
        ];
    }

    /** Make the owner a member too, as creating a workspace does. */
    public function configure(): static
    {
        return $this->afterCreating(function (Workspace $workspace): void {
            $workspace->members()->create(['user_id' => $workspace->owner_id, 'role' => Role::Owner, 'joined_at' => now()]);
        });
    }

    /** Add a member with a role. */
    public function withMember(User $user, Role $role): static
    {
        return $this->afterCreating(function (Workspace $workspace) use ($user, $role): void {
            $workspace->members()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
        });
    }
}
