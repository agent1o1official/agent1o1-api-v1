<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Billing\PlanLimit;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\PlanLimits;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Str;

/** Make an agent within the plan, with a short, unique slug that other agents and the model call it by. */
final readonly class CreateAgent
{
    /**
     * Create a new action instance.
     */
    public function __construct(private PlanLimits $limits) {}

    /**
     * Make it, with the slug given in the attributes or one from its name.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Workspace $workspace, ?User $user, string $name, array $attributes = []): Agent
    {
        $this->limits->assertCanCreate($workspace, PlanLimit::Agents);

        return Agent::query()->create([
            ...$attributes,
            'workspace_id' => $workspace->id,
            'name' => $name,
            'slug' => is_string($attributes['slug'] ?? null) && $attributes['slug'] !== '' ? $attributes['slug'] : $this->slug($workspace, $name),
            'created_by' => $user?->id,
        ]);
    }

    /** Get a slug from the name, numbered when taken. */
    public function slug(Workspace $workspace, string $name): string
    {
        $base = Str::slug($name) ?: 'agent';
        $taken = Agent::withTrashed()->where('workspace_id', $workspace->id)->where(fn (Builder $query) => $query->where('slug', $base)->orWhere('slug', 'like', "{$base}-%"))->pluck('slug')->all();

        if (! in_array($base, $taken, true)) {
            return $base;
        }

        $number = 2;

        while (in_array("{$base}-{$number}", $taken, true)) {
            $number++;
        }

        return "{$base}-{$number}";
    }
}
