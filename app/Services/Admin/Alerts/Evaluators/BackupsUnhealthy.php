<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Admin\BackupStatus;
use App\Models\Admin\AlertRule;
use App\Models\Admin\Backup;
use App\Services\Integrations\Nodes\Cast;

/** Notice, while backups are on, that none has finished lately, that the newest one failed, or that they take more room than allowed. */
final readonly class BackupsUnhealthy implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'backups_unhealthy';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['stale_hours' => 26, 'max_storage_mb' => 50_000];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        if (! config()->boolean('backups.enabled')) {
            return [];
        }

        $signals = [];
        $staleHours = Cast::int($rule->setting('stale_hours', 26));
        $newest = Backup::query()->latest('created_at')->latest('id')->first();
        $lastGood = Backup::query()->where('status', BackupStatus::Completed)->latest('finished_at')->first();

        if (! $lastGood instanceof Backup || $lastGood->finished_at === null || $lastGood->finished_at->lt(now()->subHours($staleHours))) {
            $signals[] = new AlertSignal('backups:stale', $lastGood instanceof Backup && $lastGood->finished_at !== null ? "No backup has finished in {$staleHours} hours; the last one finished {$lastGood->finished_at->toIso8601String()}." : 'No backup has finished yet.', ['stale_hours' => $staleHours, 'last_finished_at' => $lastGood?->finished_at?->toIso8601String()]);
        }

        if ($newest instanceof Backup && $newest->status === BackupStatus::Failed) {
            $signals[] = new AlertSignal('backups:failed', 'The newest backup failed: '.Cast::string($newest->getAttribute('error') ?: 'no reason given').'.', ['backup_id' => $newest->id]);
        }

        $limitMb = Cast::int($rule->setting('max_storage_mb', 50_000));
        $usedMb = (int) round(Cast::int(Backup::query()->where('status', BackupStatus::Completed)->sum('size_bytes')) / 1_048_576);

        if ($limitMb > 0 && $usedMb > $limitMb) {
            $signals[] = new AlertSignal('backups:storage', "Backups take {$usedMb} MB, more than the {$limitMb} MB allowed.", ['used_mb' => $usedMb, 'limit_mb' => $limitMb]);
        }

        return $signals;
    }
}
