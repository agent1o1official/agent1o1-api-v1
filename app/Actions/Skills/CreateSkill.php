<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Create a skill with its references and scripts. */
final readonly class CreateSkill
{
    /**
     * Create it; without a slug it gets one from its name.
     *
     * @param  array<string, mixed>  $data  validated skill fields, with optional references and scripts lists
     */
    public function handle(Workspace $workspace, User $user, array $data): Skill
    {
        return DB::transaction(function () use ($workspace, $user, $data): Skill {
            $slug = Cast::string($data['slug'] ?? null);

            $skill = Skill::query()->create([
                ...array_diff_key($data, array_flip(['references', 'scripts'])),
                'name' => Skill::uniqueName($workspace->id, Cast::string($data['name'] ?? '')),
                'workspace_id' => $workspace->id,
                'slug' => $slug !== '' ? $slug : Str::limit(Str::slug(Cast::string($data['name'] ?? '')), 248, '').'-'.Str::lower(Str::random(6)),
                'created_by' => $user->id,
            ]);

            foreach (Cast::rows($data['references'] ?? []) as $sortOrder => $reference) {
                $skill->references()->create([...$reference, 'sort_order' => $sortOrder]);
            }

            foreach (Cast::rows($data['scripts'] ?? []) as $script) {
                $skill->scripts()->create($script);
            }

            return $skill;
        });
    }
}
