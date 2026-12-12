<?php

declare(strict_types=1);

namespace App\Services\Ai\Usage;

use App\Enums\Ai\AiCallStatus;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelUsageDaily;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Sum the call log into daily usage per workspace and model, rebuilding the latest days from scratch.
 *
 * Rebuilding makes it safe to run as often as needed, and late calls land on their own day.
 */
final readonly class RollUpModelUsage
{
    public const int MAX_DAYS = 31;

    private const int INSERT_CHUNK = 500;

    /**
     * Rebuild the latest days, today included.
     *
     * @return array{days: int, rows: int}
     */
    public function handle(?int $days = null): array
    {
        $days = max(1, min($days ?? config()->integer('ai.calls.rollup_days', 2), self::MAX_DAYS));
        $rows = 0;

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $rows += $this->rollUpDay(today()->subDays($offset));
        }

        return ['days' => $days, 'rows' => $rows];
    }

    /** Rebuild one day. */
    private function rollUpDay(CarbonInterface $day): int
    {
        $now = now();

        $records = AiCallEvent::query()
            ->toBase()
            ->whereNotNull('workspace_id')
            ->where('occurred_at', '>=', $day->copy()->startOfDay())
            ->where('occurred_at', '<', $day->copy()->startOfDay()->addDay())
            ->groupBy('workspace_id', 'provider', 'model', 'own_key')
            ->select('workspace_id', 'provider', 'model', 'own_key')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as calls', [AiCallStatus::Ok->value])
            ->selectRaw('sum(case when status = ? then 0 else 1 end) as failed_calls', [AiCallStatus::Ok->value])
            ->selectRaw('sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(cache_read_tokens) as cache_read_tokens')
            ->selectRaw('sum(cache_write_tokens) as cache_write_tokens, sum(reasoning_tokens) as reasoning_tokens, sum(provider_cost_usd) as provider_cost_usd')
            ->get()
            ->map(fn (stdClass $row): array => [
                'id' => (string) Str::uuid7(),
                'date' => $day->toDateString(),
                'workspace_id' => $row->workspace_id,
                'provider' => $row->provider,
                'model' => $row->model,
                'own_key' => (bool) $row->own_key,
                'calls' => $this->number($row->calls),
                'failed_calls' => $this->number($row->failed_calls),
                'input_tokens' => $this->number($row->input_tokens),
                'output_tokens' => $this->number($row->output_tokens),
                'cache_read_tokens' => $this->number($row->cache_read_tokens),
                'cache_write_tokens' => $this->number($row->cache_write_tokens),
                'reasoning_tokens' => $this->number($row->reasoning_tokens),
                'provider_cost_usd' => round($this->number($row->provider_cost_usd, decimal: true), 6),
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->all();

        DB::transaction(function () use ($day, $records): void {
            ModelUsageDaily::query()->whereDate('date', $day->toDateString())->delete();

            foreach (array_chunk($records, self::INSERT_CHUNK) as $chunk) {
                ModelUsageDaily::query()->insert($chunk);
            }
        });

        return count($records);
    }

    /** Read a summed column, which databases return as a number or a numeric string. */
    private function number(mixed $value, bool $decimal = false): int|float
    {
        if (! is_numeric($value)) {
            return 0;
        }

        return $decimal ? (float) $value : (int) $value;
    }
}
