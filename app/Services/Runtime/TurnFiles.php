<?php

declare(strict_types=1);

namespace App\Services\Runtime;

use App\Enums\Artifacts\ArtifactOrigin;
use App\Models\Artifacts\Artifact;
use App\Models\Runtime\Turn;
use Illuminate\Support\Collection;

/** Find the files a turn made, so they can follow its reply on a channel. */
final readonly class TurnFiles
{
    /** Most files posted after one reply; the rest stay in the app. */
    public const int MAX_FILES = 10;

    /**
     * Get the newest version of each file the turn made, oldest first.
     *
     * @return list<Artifact>
     */
    public function of(Turn $turn): array
    {
        if ($turn->created_at === null) {
            return [];
        }

        return array_values(Artifact::query()
            ->where('metadata->session_id', $turn->session_id)
            ->where('origin', ArtifactOrigin::Made)
            ->where('created_at', '>=', $turn->created_at)
            ->oldest()
            ->get()
            ->groupBy('group_id')
            ->map(fn (Collection $versions): Artifact => $versions->sortByDesc('version')->firstOrFail())
            ->take(self::MAX_FILES)
            ->values()
            ->all());
    }
}
