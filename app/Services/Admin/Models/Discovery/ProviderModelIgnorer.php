<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Models\Admin\ProviderListing;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Support\Facades\DB;

/**
 * Hides staged models an operator has decided against (an old snapshot, a
 * preview nobody will use) from the "available" list and the new-model
 * alert, or brings them back. One audit entry per action.
 */
class ProviderModelIgnorer
{
    private const int AUDITED_IDS = 100;

    public function __construct(
        private readonly ProviderModelSelection $selection,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array{ids?: list<string>, filter?: array<string, mixed>}  $selection
     */
    public function ignore(SuperAdmin $actor, array $selection, string $reason): int
    {
        return $this->apply($actor, $selection, $reason, true);
    }

    /**
     * @param  array{ids?: list<string>, filter?: array<string, mixed>}  $selection
     */
    public function unignore(SuperAdmin $actor, array $selection, string $reason): int
    {
        return $this->apply($actor, $selection, $reason, false);
    }

    /**
     * @param  array{ids?: list<string>, filter?: array<string, mixed>}  $selection
     */
    private function apply(SuperAdmin $actor, array $selection, string $reason, bool $ignore): int
    {
        $ids = $this->selection->resolve($selection)
            ->filter(fn (ProviderListing $model): bool => ($model->ignored_at !== null) !== $ignore)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return 0;
        }

        DB::transaction(function () use ($actor, $ids, $reason, $ignore): void {
            foreach (array_chunk($ids, 500) as $chunk) {
                ProviderListing::query()->whereKey($chunk)->update($ignore
                    ? ['ignored_at' => now(), 'ignored_by' => $actor->getKey()]
                    : ['ignored_at' => null, 'ignored_by' => null]);
            }

            $this->audit->record($actor, $ignore ? 'models.discovery.ignored' : 'models.discovery.unignored', null, null, [
                'count' => count($ids),
                'ids' => array_slice($ids, 0, self::AUDITED_IDS),
            ], $reason);
        });

        return count($ids);
    }
}
