<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Sources\SkillSync;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hold a skill repository's sync lock while a change to it, or to one of its skills, is made.
 *
 * A change while the repository syncs is refused, so the sync never reads
 * half an edit; the route's records are read again once the lock is held.
 */
final class LockSkillSource
{
    /** Handle an incoming request. */
    public function handle(Request $request, Closure $next): Response
    {
        $source = $request->route('skillSource');
        $skill = $request->route('skill');
        $sourceId = $source instanceof SkillSource ? $source->id : ($skill instanceof Skill ? $skill->skill_source_id : null);

        if ($request->isMethodSafe() || str_ends_with($request->path(), '/sync') || $sourceId === null) {
            return $this->pass($next($request));
        }

        $lock = Cache::lock(SkillSync::lockName($sourceId), SkillSync::LOCK_SECONDS);

        abort_unless($lock->get() !== false, 409, 'This repository is syncing. Try again when it finishes.');

        try {
            foreach (['skillSource', 'skill', 'reference', 'script'] as $parameter) {
                $record = $request->route($parameter);

                if ($record instanceof Model) {
                    $record->refresh();
                }
            }

            abort_if($skill instanceof Skill && $skill->trashed(), 404);

            return $this->pass($next($request));
        } finally {
            $lock->release();
        }
    }

    /** Hand back the response the route gave. */
    private function pass(mixed $response): Response
    {
        return $response instanceof Response ? $response : response()->noContent();
    }
}
