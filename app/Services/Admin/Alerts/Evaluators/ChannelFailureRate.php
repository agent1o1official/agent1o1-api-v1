<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/** Notice replies on a messaging channel failing more than usual. */
final readonly class ChannelFailureRate implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'channel_failure_rate';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['window_minutes' => 60, 'min_messages' => 10, 'max_failure_rate' => 0.2];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $window = Cast::int($rule->setting('window_minutes', 60));
        $signals = [];
        $rows = DB::table('channel_messages')->join('channel_accounts', 'channel_accounts.id', '=', 'channel_messages.account_id')
            ->where('channel_messages.direction', 'out')->where('channel_messages.created_at', '>=', now()->subMinutes($window))
            ->selectRaw("channel_accounts.kind as channel, count(*) as total, sum(case when channel_messages.status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('channel_accounts.kind')->get();

        foreach ($rows as $row) {
            $total = Cast::int($row->total ?? 0);
            $rate = $total === 0 ? 0.0 : Cast::int($row->failed ?? 0) / $total;

            if ($total >= Cast::int($rule->setting('min_messages', 10)) && $rate > Cast::float($rule->setting('max_failure_rate', 0.2))) {
                $channel = Cast::string($row->channel ?? '');
                $signals[] = new AlertSignal($channel, sprintf('%s replies are failing: %d%% of %d in the last %d minutes.', ucfirst($channel), (int) round($rate * 100), $total, $window), ['channel' => $channel, 'total' => $total, 'rate' => round($rate, 4)]);
            }
        }

        return $signals;
    }
}
